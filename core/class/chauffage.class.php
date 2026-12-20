<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';

class chauffage extends eqLogic
{
    public const STATUS_ON = 'On';
    public const STATUS_OFF = 'Off';
    public const MODE_CHAUFFE = 'Chauffe';
    public const MODE_STOPPE = 'Stoppé';

    /**
     * Retourne une valeur de configuration numérique avec valeur par défaut
     * lorsque la clé est absente, vide ou non numérique.
     */
    public function getNumericConfig(string $_key, float $_default): float
    {
        $value = $this->getConfiguration($_key, '');
        if ($value === '' || !is_numeric($value)) {
            return $_default;
        }
        return (float) $value;
    }

    /**
     * Évalue la température extérieure si elle est configurée et numérique,
     * sinon retourne null.
     */
    private function getExternalTemperature(): ?float
    {
        $expr = trim((string) $this->getConfiguration('temperature_exterieure', ''));
        if ($expr === '') {
            return null;
        }
        $tempExterieure = jeedom::evaluateExpression($expr);
        if (!is_numeric($tempExterieure)) {
            return null;
        }
        return round((float) $tempExterieure, 1);
    }

    /**
     * Exécute une liste d'actions configurées sous une clé donnée.
     */
    private function executeActions(string $_configKey): void
    {
        $actions = $this->getConfiguration($_configKey);
        if (!is_array($actions)) {
            return;
        }
        foreach ($actions as $action) {
            if (!isset($action['cmd']) || trim((string) $action['cmd']) === '') {
                continue;
            }
            try {
                if (preg_match('/^#\d+#$/', trim((string) $action['cmd']))) {
                    $cmd = cmd::byId(str_replace('#', '', $action['cmd']));
                    if (!is_object($cmd)) {
                        continue;
                    }
                }
                $options = isset($action['options']) && is_array($action['options']) ? $action['options'] : array();
                scenarioExpression::createAndExec('action', $action['cmd'], $options);
            } catch (Exception $e) {
                log::add(
                    'chauffage',
                    'error',
                    $this->getHumanName() . __(' : Erreur lors de l\'exécution de ', __FILE__) . $action['cmd'] . __('. Détails : ', __FILE__) . $e->getMessage()
                );
            }
        }
    }

    /**
     * Calcule et enregistre les secondes par degré si une mesure de chauffe était en cours,
     * puis réinitialise systématiquement le cache 'elapsed'.
     */
    private function recordSecondsPerDegree(?float $_temperature, ?float $_tempExterieure): void
    {
        $elapsedStart = $this->getCache('elapsed', -1);
        if ($elapsedStart == -1) {
            return;
        }
        $this->setCache('elapsed', -1);

        if ($_temperature === null) {
            return;
        }

        $elapsed = microtime(true) - (float) $elapsedStart;
        $startTemp = $this->getCache('temperature', $_temperature);
        if (!is_numeric($startTemp)) {
            return;
        }

        $diff = $_temperature - (float) $startTemp;
        if ($diff >= 3 && $elapsed > 0) {
            $secondsPerDegree = round($elapsed / $diff, 1);
            $extLabel = ($_tempExterieure !== null) ? $_tempExterieure . '°C' : 'N/A';
            log::add(
                'chauffage',
                'info',
                $this->getHumanName() . ' : Mesure T° Ext. : ' . $extLabel . ' - Secondes par degré : ' . $secondsPerDegree
            );
            $spdCmd = $this->getCmd(null, 'secondsPerDegree');
            if (is_object($spdCmd)) {
                $spdCmd->event($secondsPerDegree);
            }
        }
    }

    // On passe en On
    public function on(): void
    {
        $statusCmd = $this->getCmd(null, 'status');
        if (is_object($statusCmd)) {
            $statusCmd->event(self::STATUS_ON);
        }
        $this->actionsConsignesOn();
        $this->temperature();
    }

    // On passe en Off
    public function off(): void
    {
        $temperature = null;
        $tempCmd = $this->getCmd(null, 'temperature');
        if (is_object($tempCmd)) {
            $val = $tempCmd->execCmd();
            if (is_numeric($val)) {
                $temperature = (float) $val;
            }
        }

        $this->recordSecondsPerDegree($temperature, $this->getExternalTemperature());

        $statusCmd = $this->getCmd(null, 'status');
        if (is_object($statusCmd)) {
            $statusCmd->event(self::STATUS_OFF);
        }
        $this->actionsConsignesOff();
        $this->pasDeChauffe();
    }

    // On exécute les actions de consignes on
    public function actionsConsignesOn(): void
    {
        $this->executeActions('csg_on_conf');
    }

    // On exécute les actions de consignes off
    public function actionsConsignesOff(): void
    {
        $this->executeActions('csg_off_conf');
    }

    // Sur événement changement de la température intérieure ou de la consigne
    public static function onTemperature($_options): void
    {
        if (!isset($_options['chauffage_id'])) {
            return;
        }
        $chauffage = chauffage::byId($_options['chauffage_id']);
        if (!is_object($chauffage) || $chauffage->getIsEnable() != 1) {
            return;
        }
        $chauffage->temperature();
    }

    // Gestion de la température
    public function temperature(): void
    {
        $expr = trim((string) $this->getConfiguration('temperature_interieure', ''));
        if ($expr === '') {
            return;
        }

        $rawTemperature = jeedom::evaluateExpression($expr);
        if (!is_numeric($rawTemperature)) {
            return;
        }
        $temperature = round((float) $rawTemperature, 1);

        $tempCmd = $this->getCmd(null, 'temperature');
        if (is_object($tempCmd)) {
            $tempCmd->event($temperature);
        }

        $statusCmd = $this->getCmd(null, 'status');
        if (!is_object($statusCmd) || $statusCmd->execCmd() !== self::STATUS_ON) {
            return;
        }

        $consigneCmd = $this->getCmd(null, 'consigne');
        if (!is_object($consigneCmd)) {
            return;
        }
        $rawConsigne = $consigneCmd->execCmd();
        if (!is_numeric($rawConsigne)) {
            return;
        }
        $consigne = (float) $rawConsigne;

        $consigneMin = $consigne - $this->getNumericConfig('hysteresis_min', 1);
        $consigneMax = $consigne + $this->getNumericConfig('hysteresis_max', 1);

        if ($temperature <= $consigneMin) {
            $this->chauffe();
        } elseif ($temperature >= $consigneMax) {
            $this->pasDeChauffe();
            $this->recordSecondsPerDegree($temperature, $this->getExternalTemperature());
        }
    }

    // On chauffe
    public function chauffe(): void
    {
        $modeCmd = $this->getCmd(null, 'mode');
        if (!is_object($modeCmd) || $modeCmd->execCmd() === self::MODE_CHAUFFE) {
            return;
        }

        $modeCmd->event(self::MODE_CHAUFFE);
        $this->actionsChauffage();
        $this->setCache('retries', max(0, (int) $this->getNumericConfig('nombre_essais', 1)));
        $this->setCache('elapsed', microtime(true));

        $tempCmd = $this->getCmd(null, 'temperature');
        if (is_object($tempCmd)) {
            $this->setCache('temperature', $tempCmd->execCmd());
        }
        log::add('chauffage', 'info', $this->getHumanName() . ' : Chauffage On');
    }

    // On exécute les actions chauffage
    public function actionsChauffage(): void
    {
        $this->executeActions('chf_oui_conf');
    }

    // On ne chauffe plus
    public function pasDeChauffe(): void
    {
        $modeCmd = $this->getCmd(null, 'mode');
        if (!is_object($modeCmd) || $modeCmd->execCmd() === self::MODE_STOPPE) {
            return;
        }

        $modeCmd->event(self::MODE_STOPPE);
        $this->actionsPasDeChauffage();
        $this->setCache('retries', max(0, (int) $this->getNumericConfig('nombre_essais', 1)));
        log::add('chauffage', 'info', $this->getHumanName() . ' : Chauffage Off');
    }

    // On exécute les actions d'arrêt chauffage
    public function actionsPasDeChauffage(): void
    {
        $this->executeActions('chf_non_conf');
    }

    public function getNextState(): ?array
    {
        try {
            $plugin = plugin::byId('calendar');
            if (!is_object($plugin) || $plugin->isActive() != 1) {
                return null;
            }
        } catch (Exception $ex) {
            return null;
        }
        if (!class_exists('calendar_event')) {
            return null;
        }

        $mode = $this->getCmd(null, 'status_on');
        if (!is_object($mode)) {
            return null;
        }

        $next = null;
        $events = calendar_event::searchByCmd($mode->getId());
        if (!is_array($events) || count($events) === 0) {
            return null;
        }

        $minTimestamp = time() + 120;
        $cmdTag = '#' . $mode->getId() . '#';

        foreach ($events as $event) {
            $calendar = $event->getEqLogic();
            if (!is_object($calendar)) {
                continue;
            }
            $stateCalendar = $calendar->getCmd(null, 'state');
            if ($calendar->getIsEnable() == 0 || (is_object($stateCalendar) && $stateCalendar->execCmd() != 1)) {
                continue;
            }

            $position = null;
            $startParams = $event->getCmd_param('start');
            if (is_array($startParams)) {
                foreach ($startParams as $action) {
                    if (isset($action['cmd']) && $action['cmd'] == $cmdTag) {
                        $position = 'start';
                    }
                }
            }
            $endParams = $event->getCmd_param('end');
            if (is_array($endParams)) {
                foreach ($endParams as $action) {
                    if (isset($action['cmd']) && $action['cmd'] == $cmdTag) {
                        $position = ($position === 'start') ? null : 'end';
                    }
                }
            }

            $nextOccurence = $event->nextOccurrence($position, true);
            if (!is_array($nextOccurence) || empty($nextOccurence['date'])) {
                continue;
            }

            $occTimestamp = strtotime($nextOccurence['date']);
            if ($occTimestamp === false || $occTimestamp <= $minTimestamp) {
                continue;
            }

            if ($next === null || strtotime($next['date']) > $occTimestamp) {
                $next = array(
                    'date' => $nextOccurence['date'],
                    'event' => $event,
                    'calendar_id' => $calendar->getId(),
                    'cmd' => $mode->getId(),
                    'type' => 'mode',
                );
            }
        }

        return $next;
    }

    public static function cron()
    {
        foreach (chauffage::byType('chauffage', true) as $chauffage) {
            $tempExterieure = $chauffage->getExternalTemperature();
            if ($tempExterieure !== null) {
                $extTempCmd = $chauffage->getCmd(null, 'extTemperature');
                if (is_object($extTempCmd)) {
                    $extTempCmd->event($tempExterieure);
                }
            }

            $retries = (int) $chauffage->getCache('retries', 0);
            if ($retries > 0) {
                $retries--;
                $chauffage->setCache('retries', $retries);

                $modeCmd = $chauffage->getCmd(null, 'mode');
                if (is_object($modeCmd)) {
                    switch ($modeCmd->execCmd()) {
                        case self::MODE_CHAUFFE:
                            $chauffage->actionsChauffage();
                            break;
                        case self::MODE_STOPPE:
                            $chauffage->actionsPasDeChauffage();
                            break;
                    }
                }
            }

            $nextState = $chauffage->getNextState();
            $nextOnDateCmd = $chauffage->getCmd(null, 'nextOnDate');

            if ($nextState === null) {
                if (is_object($nextOnDateCmd) && $nextOnDateCmd->execCmd() !== '') {
                    $nextOnDateCmd->event('');
                }
                continue;
            }

            $secondesParDegreConfig = $chauffage->getNumericConfig('secondes_par_degre', 0);
            $statusCmd = $chauffage->getCmd(null, 'status');
            $isOff = !is_object($statusCmd) || $statusCmd->execCmd() !== self::STATUS_ON;

            if ($secondesParDegreConfig > 0 && $isOff) {
                $nextTime = strtotime($nextState['date']);
                if ($nextTime === false) {
                    continue;
                }
                $diffTime = $nextTime - time();

                $tempCmd = $chauffage->getCmd(null, 'temperature');
                $consigneCmd = $chauffage->getCmd(null, 'consigne');
                if (!is_object($tempCmd) || !is_object($consigneCmd)) {
                    continue;
                }

                $rawTemp = $tempCmd->execCmd();
                $rawConsigne = $consigneCmd->execCmd();
                if (!is_numeric($rawTemp) || !is_numeric($rawConsigne)) {
                    continue;
                }

                $temperature = (float) $rawTemp;
                $consigne = (float) $rawConsigne;
                $temperatureVisee = $consigne + $chauffage->getNumericConfig('hysteresis_max', 1);
                $tempSecParDegre = $chauffage->getNumericConfig('temp_sec_par_degre', 0);
                $diffTemp = max(0.0, $temperatureVisee - $temperature);

                // Interpolation linéaire si sonde extérieure valide et bornes distinctes
                if ($tempExterieure !== null && $temperatureVisee != $tempSecParDegre) {
                    $slope = (0.0 - $secondesParDegreConfig) / ($temperatureVisee - $tempSecParDegre);
                    $secondesParDegre = max(0.0, $secondesParDegreConfig + ($tempExterieure - $tempSecParDegre) * $slope);
                } else {
                    $secondesParDegre = max(0.0, $secondesParDegreConfig);
                }

                $anticipation = $secondesParDegre * $diffTemp;
                $anticipatedTime = $nextTime - (int) round($anticipation);

                if (is_object($nextOnDateCmd)) {
                    $nextOnDateCmd->event(date('H:i', $anticipatedTime));
                }

                if ($diffTemp > 0 && $diffTime <= $anticipation) {
                    $chauffage->on();
                    // Force la chauffe si la température actuelle se trouve dans la bande morte d'hystérésis
                    if ($temperature < $temperatureVisee) {
                        $chauffage->chauffe();
                    }
                    $extLabel = ($tempExterieure !== null) ? $tempExterieure . '°C' : 'N/A';
                    log::add(
                        'chauffage',
                        'info',
                        $chauffage->getHumanName() . ' : Anticipation déclenchée (T° Ext. : ' . $extLabel . ', Secondes par degré : ' . round($secondesParDegre, 1) . ')'
                    );
                }
            } else {
                if (is_object($nextOnDateCmd)) {
                    $nextOnDateCmd->event(substr($nextState['date'], 11, 5));
                }
            }
        }
    }

    // Fonction exécutée automatiquement après la sauvegarde (création ou mise à jour) de l'équipement
    public function postSave()
    {
        $minConsigne = $this->getNumericConfig('consigne_min', 10);
        $maxConsigne = $this->getNumericConfig('consigne_max', 30);
        if ($minConsigne > $maxConsigne) {
            $tmp = $minConsigne;
            $minConsigne = $maxConsigne;
            $maxConsigne = $tmp;
        }

        // Consigne
        $consigne = $this->getCmd(null, 'consigne');
        $isNewConsigne = !is_object($consigne);
        if ($isNewConsigne) {
            $consigne = new chauffageCmd();
            $consigne->setUnite('°C');
            $consigne->setName(__('Consigne', __FILE__));
            $consigne->setIsVisible(1);
            $consigne->setIsHistorized(0);
        }
        $consigne->setEqLogic_id($this->getId());
        $consigne->setType('info');
        $consigne->setSubType('numeric');
        $consigne->setLogicalId('consigne');
        $consigne->setConfiguration('minValue', $minConsigne);
        $consigne->setConfiguration('maxValue', $maxConsigne);
        $consigne->setOrder(1);
        $consigne->save();
        if ($isNewConsigne || !is_numeric($consigne->execCmd())) {
            $defaultConsigne = max($minConsigne, min($maxConsigne, 19.0));
            $consigne->event($defaultConsigne);
        }

        // Thermostat
        $thermostat = $this->getCmd(null, 'thermostat');
        if (!is_object($thermostat)) {
            $thermostat = new chauffageCmd();
            $thermostat->setUnite('°C');
            $thermostat->setName(__('Thermostat', __FILE__));
            $thermostat->setIsVisible(1);
            $thermostat->setIsHistorized(0);
        }
        $thermostat->setEqLogic_id($this->getId());
        $thermostat->setType('action');
        $thermostat->setSubType('slider');
        $thermostat->setLogicalId('thermostat');
        $thermostat->setValue($consigne->getId());
        $thermostat->setConfiguration('minValue', $minConsigne);
        $thermostat->setConfiguration('maxValue', $maxConsigne);
        $thermostat->setOrder(2);
        $thermostat->save();

        // Statut Chauffage
        $status = $this->getCmd(null, 'status');
        $isNewStatus = !is_object($status);
        if ($isNewStatus) {
            $status = new chauffageCmd();
            $status->setName(__('Statut', __FILE__));
            $status->setIsVisible(1);
            $status->setIsHistorized(0);
        }
        $status->setEqLogic_id($this->getId());
        $status->setLogicalId('status');
        $status->setType('info');
        $status->setSubType('string');
        $status->setOrder(3);
        $status->save();
        if ($isNewStatus || $status->execCmd() === '') {
            $status->event(self::STATUS_OFF);
        }

        $statusOn = $this->getCmd(null, 'status_on');
        if (!is_object($statusOn)) {
            $statusOn = new chauffageCmd();
            $statusOn->setName(__('Statut On', __FILE__));
            $statusOn->setIsVisible(1);
            $statusOn->setIsHistorized(0);
        }
        $statusOn->setEqLogic_id($this->getId());
        $statusOn->setType('action');
        $statusOn->setSubType('other');
        $statusOn->setLogicalId('status_on');
        $statusOn->setValue($status->getId());
        $statusOn->setOrder(4);
        $statusOn->save();

        $statusOff = $this->getCmd(null, 'status_off');
        if (!is_object($statusOff)) {
            $statusOff = new chauffageCmd();
            $statusOff->setName(__('Statut Off', __FILE__));
            $statusOff->setIsVisible(1);
            $statusOff->setIsHistorized(0);
        }
        $statusOff->setEqLogic_id($this->getId());
        $statusOff->setType('action');
        $statusOff->setSubType('other');
        $statusOff->setLogicalId('status_off');
        $statusOff->setValue($status->getId());
        $statusOff->setOrder(5);
        $statusOff->save();

        $temperature = $this->getCmd(null, 'temperature');
        if (!is_object($temperature)) {
            $temperature = new chauffageCmd();
            $temperature->setName(__('Température', __FILE__));
            $temperature->setIsVisible(1);
            $temperature->setIsHistorized(0);
        }
        $temperature->setEqLogic_id($this->getId());
        $temperature->setType('info');
        $temperature->setSubType('numeric');
        $temperature->setLogicalId('temperature');
        $temperature->setUnite('°C');
        $temperature->setOrder(6);
        $temperature->save();

        $extTemperature = $this->getCmd(null, 'extTemperature');
        if (!is_object($extTemperature)) {
            $extTemperature = new chauffageCmd();
            $extTemperature->setName(__('Température extérieure', __FILE__));
            $extTemperature->setIsVisible(1);
            $extTemperature->setIsHistorized(0);
        }
        $extTemperature->setEqLogic_id($this->getId());
        $extTemperature->setType('info');
        $extTemperature->setSubType('numeric');
        $extTemperature->setLogicalId('extTemperature');
        $extTemperature->setUnite('°C');
        $extTemperature->setOrder(7);
        $extTemperature->save();

        // Mode chauffage
        $mode = $this->getCmd(null, 'mode');
        $isNewMode = !is_object($mode);
        if ($isNewMode) {
            $mode = new chauffageCmd();
            $mode->setName(__('Mode', __FILE__));
            $mode->setIsVisible(1);
            $mode->setIsHistorized(0);
        }
        $mode->setEqLogic_id($this->getId());
        $mode->setLogicalId('mode');
        $mode->setType('info');
        $mode->setSubType('string');
        $mode->setOrder(8);
        $mode->save();
        if ($isNewMode || $mode->execCmd() === '') {
            $mode->event(self::MODE_STOPPE);
        }

        // État suivant
        $nextOnState = $this->getCmd(null, 'nextOnDate');
        if (!is_object($nextOnState)) {
            $nextOnState = new chauffageCmd();
            $nextOnState->setName(__('Etat on suivant', __FILE__));
            $nextOnState->setIsVisible(1);
            $nextOnState->setIsHistorized(0);
        }
        $nextOnState->setEqLogic_id($this->getId());
        $nextOnState->setLogicalId('nextOnDate');
        $nextOnState->setType('info');
        $nextOnState->setSubType('string');
        $nextOnState->setOrder(9);
        $nextOnState->save();

        $secondsPerDegree = $this->getCmd(null, 'secondsPerDegree');
        if (!is_object($secondsPerDegree)) {
            $secondsPerDegree = new chauffageCmd();
            $secondsPerDegree->setName(__('Secondes par degré', __FILE__));
            $secondsPerDegree->setIsVisible(1);
            $secondsPerDegree->setIsHistorized(0);
        }
        $secondsPerDegree->setEqLogic_id($this->getId());
        $secondsPerDegree->setType('info');
        $secondsPerDegree->setSubType('numeric');
        $secondsPerDegree->setLogicalId('secondsPerDegree');
        $secondsPerDegree->setOrder(10);
        $secondsPerDegree->save();

        $listener = listener::byClassAndFunction('chauffage', 'onTemperature', array('chauffage_id' => intval($this->getId())));
        if ($this->getIsEnable() == 1) {
            if (!is_object($listener)) {
                $listener = new listener();
            }
            $listener->setClass('chauffage');
            $listener->setFunction('onTemperature');
            $listener->setOption(array('chauffage_id' => intval($this->getId())));
            $listener->emptyEvent();

            $tempExpr = (string) $this->getConfiguration('temperature_interieure', '');
            if (preg_match_all('/#([0-9]+)#/', $tempExpr, $matches) && !empty($matches[1])) {
                foreach (array_unique($matches[1]) as $cmdId) {
                    $listener->addEvent($cmdId);
                }
            }
            $listener->addEvent($consigne->getId());
            $listener->save();
        } else {
            if (is_object($listener)) {
                $listener->remove();
            }
        }
    }

    // Fonction exécutée automatiquement avant la suppression de l'équipement
    public function preRemove()
    {
        $listener = listener::byClassAndFunction('chauffage', 'onTemperature', array('chauffage_id' => intval($this->getId())));
        if (is_object($listener)) {
            $listener->remove();
        }
    }

    // Permet de modifier l'affichage du widget
    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        $version = jeedom::versionAlias($_version);

        $replace['#couleurFond#'] = $replace['#background-color#'] ?? 'transparent';
        $replace['#couleur#'] = 'var(--txt-color, inherit)';

        $obj = $this->getCmd(null, 'status');
        $replace['#statut#'] = is_object($obj) ? $obj->execCmd() : self::STATUS_OFF;
        $replace['#idStatut#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'status_on');
        $replace['#idStatutOn#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'status_off');
        $replace['#idStatutOff#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'temperature');
        $replace['#temperature#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idTemperature#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'extTemperature');
        $replace['#temperatureExterieure#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idTemperatureExterieure#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'mode');
        $replace['#mode#'] = is_object($obj) ? $obj->execCmd() : self::MODE_STOPPE;
        $replace['#idMode#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'consigne');
        $replace['#consigne#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idConsigne#'] = is_object($obj) ? $obj->getId() : '';
        $replace['#minConsigne#'] = is_object($obj) ? $obj->getConfiguration('minValue', '') : '';
        $replace['#maxConsigne#'] = is_object($obj) ? $obj->getConfiguration('maxValue', '') : '';
        $replace['#stepConsigne#'] = 0.5;

        $obj = $this->getCmd(null, 'thermostat');
        $replace['#idThermostat#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'nextOnDate');
        $replace['#nextOnDate#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idNextOnDate#'] = is_object($obj) ? $obj->getId() : '';

        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'chauffage_display', 'chauffage')));
    }
}

class chauffageCmd extends cmd
{
    public function execute($_options = array())
    {
        $eqLogic = $this->getEqLogic();
        if (!is_object($eqLogic) || $eqLogic->getIsEnable() != 1) {
            return;
        }

        switch ($this->getLogicalId()) {
            case 'status_on':
                $eqLogic->on();
                break;

            case 'status_off':
                $eqLogic->off();
                break;

            case 'thermostat':
                if (!isset($_options['slider']) || $_options['slider'] === '' || !is_numeric($_options['slider'])) {
                    return;
                }
                $value = round((float) $_options['slider'], 1);
                $min = $eqLogic->getNumericConfig('consigne_min', -INF);
                $max = $eqLogic->getNumericConfig('consigne_max', INF);
                $value = max($min, min($max, $value));

                $consigneCmd = $eqLogic->getCmd(null, 'consigne');
                if (is_object($consigneCmd)) {
                    $consigneCmd->event($value);
                }
                break;
        }
    }
}
