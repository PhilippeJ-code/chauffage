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

    private const DAYS_FR = array('Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.');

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
     * Extrait les identifiants uniques de commandes Jeedom (#123#) présents dans une expression.
     *
     * @return string[]
     */
    private static function extractCmdIds(string $_expr): array
    {
        if (preg_match_all('/#([0-9]+)#/', $_expr, $matches) && !empty($matches[1])) {
            return array_values(array_unique($matches[1]));
        }
        return array();
    }

    /**
     * Formate la date/heure de la prochaine chauffe en précisant le jour si différent d'aujourd'hui.
     */
    private static function formatNextOnDate(int $_timestamp): string
    {
        $today = date('Y-m-d');
        $targetDay = date('Y-m-d', $_timestamp);
        $hour = date('H:i', $_timestamp);

        if ($targetDay === $today) {
            return $hour;
        }
        if ($targetDay === date('Y-m-d', strtotime('+1 day'))) {
            return 'Dem. ' . $hour;
        }
        $dayIdx = (int) date('w', $_timestamp);
        return self::DAYS_FR[$dayIdx] . ' ' . $hour;
    }

    /**
     * Met à jour une commande binaire uniquement si sa valeur a changé.
     */
    private function updateBinaryCmd(string $_logicalId, int $_value): void
    {
        $cmd = $this->getCmd(null, $_logicalId);
        if (!is_object($cmd)) {
            return;
        }
        $normalized = ($_value !== 0) ? 1 : 0;
        $current = $cmd->execCmd();
        if ($current === '' || !is_numeric($current) || (int) $current !== $normalized) {
            $cmd->event($normalized);
        }
    }

    /**
     * Retourne la date de collecte la plus ancienne parmi les sondes d'une expression.
     */
    private static function getOldestCollectDate(string $_expr): ?string
    {
        $cmdIds = self::extractCmdIds($_expr);
        if (empty($cmdIds)) {
            return null;
        }
        $oldestTs = null;
        $oldestStr = null;
        foreach ($cmdIds as $cmdId) {
            $srcCmd = cmd::byId($cmdId);
            if (!is_object($srcCmd)) {
                continue;
            }
            $dateStr = $srcCmd->getCollectDate();
            if (empty($dateStr)) {
                $dateStr = $srcCmd->getValueDate();
            }
            if (empty($dateStr)) {
                continue;
            }
            $ts = strtotime($dateStr);
            if ($ts !== false && ($oldestTs === null || $ts < $oldestTs)) {
                $oldestTs = $ts;
                $oldestStr = $dateStr;
            }
        }
        return $oldestStr;
    }

    /**
     * Retourne les informations complètes de diagnostic pour la modale Santé.
     *
     * @return array<string, mixed>
     */
    public function getHealthInfo(): array
    {
        $statusCmd = $this->getCmd(null, 'status');
        $modeCmd = $this->getCmd(null, 'mode');
        $tempCmd = $this->getCmd(null, 'temperature');
        $extTempCmd = $this->getCmd(null, 'extTemperature');
        $consigneCmd = $this->getCmd(null, 'consigne');
        $heatingTimeCmd = $this->getCmd(null, 'heatingTime');
        $openingCmd = $this->getCmd(null, 'openingState');
        $sensorAlertCmd = $this->getCmd(null, 'sensorAlert');

        $listenersCount = 0;
        foreach (array('onTemperature', 'onExternalTemperature', 'onOpening') as $fn) {
            $listener = listener::byClassAndFunction('chauffage', $fn, array('chauffage_id' => intval($this->getId())));
            if (is_object($listener)) {
                $listenersCount++;
            }
        }

        $openings = $this->getConfiguration('ouvertures_conf');
        $hasOpenings = is_array($openings) && !empty($openings);

        return array(
            'id' => $this->getId(),
            'name' => $this->getHumanName(true),
            'link' => $this->getLinkToConfiguration(),
            'isEnable' => ((int) $this->getIsEnable() === 1),
            'status' => is_object($statusCmd) ? (string) $statusCmd->execCmd() : self::STATUS_OFF,
            'mode' => is_object($modeCmd) ? (string) $modeCmd->execCmd() : self::MODE_STOPPE,
            'temperature' => is_object($tempCmd) ? $tempCmd->execCmd() : '',
            'extTemperature' => is_object($extTempCmd) ? $extTempCmd->execCmd() : '',
            'consigne' => is_object($consigneCmd) ? $consigneCmd->execCmd() : '',
            'sensorCollectDate' => self::getOldestCollectDate((string) $this->getConfiguration('temperature_interieure', '')),
            'extCollectDate' => self::getOldestCollectDate((string) $this->getConfiguration('temperature_exterieure', '')),
            'sensorMute' => ((int) $this->getCache('sensor_mute', 0) === 1) || (is_object($sensorAlertCmd) && (int) $sensorAlertCmd->execCmd() === 1),
            'watchdogDelay' => (int) $this->getNumericConfig('delai_sonde_muette', 0),
            'hasOpenings' => $hasOpenings,
            'openingState' => is_object($openingCmd) && (int) $openingCmd->execCmd() === 1,
            'windowPause' => ((int) $this->getCache('window_pause', 0) === 1),
            'shortCycleWait' => (string) $this->getCache('short_cycle_wait', ''),
            'heatingTime' => is_object($heatingTimeCmd) && is_numeric($heatingTimeCmd->execCmd()) ? (int) $heatingTimeCmd->execCmd() : 0,
            'secondesParDegre' => $this->getNumericConfig('secondes_par_degre', 0),
            'tempsInertie' => $this->getNumericConfig('temps_inertie', 0),
            'autoLearn' => ((int) $this->getConfiguration('auto_learn_spd', 0) === 1),
            'learnCount' => (int) $this->getCache('learn_count', 0),
            'learnModel' => $this->getLearningModelLabel(),
            'learnLastStatus' => is_array($this->getCache('learn_last_status', array())) ? $this->getCache('learn_last_status', array()) : array(),
            'listenersCount' => $listenersCount,
            'retries' => (int) $this->getCache('retries', 0),
        );
    }

    /**
     * Résumé santé affiché dans la page globale Jeedom (Analyse > Santé).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function health(): array
    {
        $return = array();
        $eqLogics = chauffage::byType('chauffage');

        $totalCount = count($eqLogics);
        $enabledCount = 0;
        $heatingCount = 0;
        $totalListeners = 0;
        $muteZones = array();
        $missingSensorZones = array();
        $missingListenerZones = array();
        $pausedZones = array();
        $usesAnticipation = false;

        foreach ($eqLogics as $eqLogic) {
            $info = $eqLogic->getHealthInfo();
            $plainName = $eqLogic->getHumanName(false);

            if (!$info['isEnable']) {
                continue;
            }
            $enabledCount++;
            $totalListeners += (int) $info['listenersCount'];

            if ($info['mode'] === self::MODE_CHAUFFE) {
                $heatingCount++;
            }
            if (trim((string) $eqLogic->getConfiguration('temperature_interieure', '')) === '') {
                $missingSensorZones[] = $plainName;
            } elseif ($info['sensorMute']) {
                $muteZones[] = $plainName;
            }
            if ((int) $info['listenersCount'] === 0) {
                $missingListenerZones[] = $plainName;
            }
            if ($info['windowPause']) {
                $pausedZones[] = $plainName;
            }
            if ($info['secondesParDegre'] > 0) {
                $usesAnticipation = true;
            }
        }

        // 1. Équipements actifs et en chauffe
        $return[] = array(
            'test' => __('Équipements actifs', __FILE__),
            'result' => $enabledCount . ' / ' . $totalCount . ' (' . $heatingCount . ' ' . __('en chauffe', __FILE__) . ')',
            'advice' => '',
            'state' => true,
        );

        // 2. Sondes de température intérieure
        $sensorIssues = array();
        if (!empty($muteZones)) {
            $sensorIssues[] = __('Muette(s) : ', __FILE__) . implode(', ', $muteZones);
        }
        if (!empty($missingSensorZones)) {
            $sensorIssues[] = __('Non configurée(s) : ', __FILE__) . implode(', ', $missingSensorZones);
        }
        $sensorsOk = empty($sensorIssues);
        $return[] = array(
            'test' => __('Sondes intérieures', __FILE__),
            'result' => $sensorsOk ? __('OK', __FILE__) : implode(' | ', $sensorIssues),
            'advice' => $sensorsOk ? '' : __('Vérifiez la configuration et la pile des sondes de température intérieure concernées.', __FILE__),
            'state' => $sensorsOk,
        );

        // 3. Listeners actifs
        $listenersOk = empty($missingListenerZones);
        $return[] = array(
            'test' => __('Listeners actifs', __FILE__),
            'result' => $listenersOk
                ? __('OK', __FILE__) . ' (' . $totalListeners . ')'
                : __('Manquant(s) : ', __FILE__) . implode(', ', $missingListenerZones),
            'advice' => $listenersOk ? '' : __('Sauvegardez de nouveau les équipements concernés pour recréer leurs listeners.', __FILE__),
            'state' => $listenersOk,
        );

        // 4. Pauses ouvertures
        $return[] = array(
            'test' => __('Pauses ouvertures', __FILE__),
            'result' => empty($pausedZones)
                ? __('Aucune', __FILE__)
                : count($pausedZones) . ' (' . implode(', ', $pausedZones) . ')',
            'advice' => '',
            'state' => true,
        );

        // 5. Plugin Agenda (si l'anticipation calendrier est utilisée)
        if ($usesAnticipation) {
            $calendarOk = false;
            try {
                $calendarPlugin = plugin::byId('calendar');
                $calendarOk = is_object($calendarPlugin) && (int) $calendarPlugin->isActive() === 1;
            } catch (Exception $e) {
                $calendarOk = false;
            }
            $return[] = array(
                'test' => __('Plugin Agenda (anticipation)', __FILE__),
                'result' => $calendarOk ? __('Actif', __FILE__) : __('Inactif', __FILE__),
                'advice' => $calendarOk ? '' : __('Installez et activez le plugin Agenda (calendar) pour utiliser l\'anticipation de chauffe.', __FILE__),
                'state' => $calendarOk,
            );
        }

        return $return;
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
     * Met à jour la commande extTemperature uniquement si la valeur a changé.
     */
    public function refreshExternalTemperature(): ?float
    {
        $tempExterieure = $this->getExternalTemperature();
        if ($tempExterieure === null) {
            return null;
        }
        $extTempCmd = $this->getCmd(null, 'extTemperature');
        if (is_object($extTempCmd)) {
            $current = $extTempCmd->execCmd();
            if (!is_numeric($current) || round((float) $current, 1) !== $tempExterieure) {
                $extTempCmd->event($tempExterieure);
            }
        }
        return $tempExterieure;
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
     * Marque le cycle d'apprentissage en cours comme perturbé (ouverture, anti-court-cycle...).
     */
    private function markLearningTainted(string $_reason): void
    {
        if ($this->getCache('elapsed', -1) != -1) {
            $this->setCache('learning_tainted', 1);
            $this->setCache('learning_taint_reason', $_reason);
        }
    }

    /**
     * Invalide immédiatement la mesure en cours et l'éventuelle rétroaction d'anticipation.
     */
    private function invalidateLearningCycle(string $_reason): void
    {
        $wasMeasuring = ($this->getCache('elapsed', -1) != -1);
        $this->setCache('elapsed', -1);
        $this->setCache('rise_start_ts', -1);
        $this->setCache('learning_tainted', 0);
        $this->setCache('learning_taint_reason', '');
        $this->setCache('anticipation_target_ts', 0);
        $this->setCache('anticipation_reached_ts', 0);

        if ($wasMeasuring && (int) $this->getConfiguration('auto_learn_spd', 0) === 1) {
            $this->setCache('learn_last_status', array(
                'date' => date('d/m H:i'),
                'accepted' => false,
                'reason' => $_reason,
                'spd_raw' => 0,
                'spd_norm' => 0,
                't_ext' => null,
                'diff' => 0,
                'dead_time' => null,
            ));
            log::add('chauffage', 'info', $this->getHumanName() . ' : Apprentissage annulé (' . $_reason . ')');
        }
    }

    /**
     * Réinitialise complètement l'historique d'apprentissage et le temps d'inertie.
     */
    public function resetLearning(): void
    {
        $this->setCache('learn_count', 0);
        $this->setCache('learn_samples', array());
        $this->setCache('learn_last_status', array());
        $this->setCache('elapsed', -1);
        $this->setCache('rise_start_ts', -1);
        $this->setCache('learning_tainted', 0);
        $this->setCache('learning_taint_reason', '');
        $this->setCache('anticipation_target_ts', 0);
        $this->setCache('anticipation_reached_ts', 0);

        $this->setConfiguration('temps_inertie', 0);
        $this->save(true);
        log::add('chauffage', 'info', $this->getHumanName() . ' : Historique d\'apprentissage réinitialisé');
    }

    /**
     * Calcule la régression linéaire (spd = a * t_ext + b) sur l'historique glissant
     * des mesures valides si au moins 5 points couvrent >= 5 °C d'écart extérieur.
     *
     * @param array<int, array<string, mixed>> $_samples
     * @return array{a: float, b: float, count: int}|null
     */
    private static function computeLinearRegression(array $_samples): ?array
    {
        $points = array();
        foreach ($_samples as $sample) {
            if (
                isset($sample['t_ext'], $sample['spd_raw'])
                && $sample['t_ext'] !== null
                && is_numeric($sample['t_ext'])
                && is_numeric($sample['spd_raw'])
                && (float) $sample['spd_raw'] > 0
            ) {
                $points[] = array((float) $sample['t_ext'], (float) $sample['spd_raw']);
            }
        }

        $n = count($points);
        if ($n < 5) {
            return null;
        }

        $xs = array_column($points, 0);
        if ((max($xs) - min($xs)) < 5.0) {
            return null;
        }

        $sumX = 0.0;
        $sumY = 0.0;
        foreach ($points as $pt) {
            $sumX += $pt[0];
            $sumY += $pt[1];
        }
        $meanX = $sumX / $n;
        $meanY = $sumY / $n;

        $sxx = 0.0;
        $sxy = 0.0;
        foreach ($points as $pt) {
            $dx = $pt[0] - $meanX;
            $sxx += $dx * $dx;
            $sxy += $dx * ($pt[1] - $meanY);
        }
        if ($sxx <= 0.0) {
            return null;
        }

        $a = $sxy / $sxx;
        // Contrainte physique : plus il fait froid dehors, plus la montée est lente (pente <= 0)
        if ($a > 0.0) {
            return null;
        }

        $b = $meanY - $a * $meanX;
        return array('a' => $a, 'b' => $b, 'count' => $n);
    }

    /**
     * Retourne un libellé court décrivant le modèle d'anticipation actuellement actif.
     */
    private function getLearningModelLabel(): string
    {
        if ((int) $this->getConfiguration('auto_learn_spd', 0) === 1) {
            $samples = $this->getCache('learn_samples', array());
            if (is_array($samples)) {
                $reg = self::computeLinearRegression($samples);
                if ($reg !== null) {
                    return __('Régression', __FILE__) . ' (' . $reg['count'] . ' pts)';
                }
            }
        }
        return __('Linéaire', __FILE__);
    }

    /**
     * Estime les secondes par degré pour une température extérieure donnée :
     * utilise la régression 2 paramètres si suffisante, sinon l'interpolation 1 paramètre.
     */
    private function estimateSecondsPerDegree(?float $_tempExterieure, float $_temperatureVisee): float
    {
        if ((int) $this->getConfiguration('auto_learn_spd', 0) === 1 && $_tempExterieure !== null) {
            $samples = $this->getCache('learn_samples', array());
            if (is_array($samples)) {
                $reg = self::computeLinearRegression($samples);
                if ($reg !== null) {
                    $predicted = $reg['a'] * $_tempExterieure + $reg['b'];
                    if ($predicted >= 60.0 && $predicted <= 36000.0) {
                        return $predicted;
                    }
                }
            }
        }

        $secondesParDegreConfig = $this->getNumericConfig('secondes_par_degre', 0);
        $tempSecParDegre = $this->getNumericConfig('temp_sec_par_degre', 0);

        if ($_tempExterieure !== null && $_temperatureVisee != $tempSecParDegre) {
            $slope = (0.0 - $secondesParDegreConfig) / ($_temperatureVisee - $tempSecParDegre);
            return max(0.0, $secondesParDegreConfig + ($_tempExterieure - $tempSecParDegre) * $slope);
        }

        return max(0.0, $secondesParDegreConfig);
    }

    /**
     * Calcule et enregistre les secondes par degré (hors temps mort d'inertie) si une mesure
     * de chauffe était en cours, puis met à jour l'apprentissage si activé.
     */
    private function recordSecondsPerDegree(?float $_temperature, ?float $_tempExterieure): void
    {
        $elapsedStart = $this->getCache('elapsed', -1);
        if ($elapsedStart == -1) {
            return;
        }
        $now = microtime(true);
        $tainted = ((int) $this->getCache('learning_tainted', 0) === 1);
        $taintReason = (string) $this->getCache('learning_taint_reason', __('cycle perturbé', __FILE__));
        $riseStartTs = $this->getCache('rise_start_ts', -1);
        $riseStartTemp = $this->getCache('rise_start_temp', null);
        $extStart = $this->getCache('ext_temperature_start', null);

        $this->setCache('elapsed', -1);
        $this->setCache('rise_start_ts', -1);
        $this->setCache('learning_tainted', 0);
        $this->setCache('learning_taint_reason', '');

        if ($_temperature === null) {
            return;
        }

        $startTemp = $this->getCache('temperature', $_temperature);
        if (!is_numeric($startTemp)) {
            return;
        }
        $startTempFloat = (float) $startTemp;
        $totalDiff = $_temperature - $startTempFloat;
        $minDiff = max(0.5, $this->getNumericConfig('learn_min_diff', 1.5));

        if ($totalDiff < $minDiff) {
            return;
        }

        // Température extérieure moyenne entre début et fin du cycle
        $avgExtTemp = $_tempExterieure;
        if (is_numeric($extStart) && $_tempExterieure !== null) {
            $avgExtTemp = round(((float) $extStart + $_tempExterieure) / 2.0, 1);
        } elseif ($avgExtTemp === null && is_numeric($extStart)) {
            $avgExtTemp = round((float) $extStart, 1);
        }

        // Séparation temps mort d'inertie vs pente de montée effective
        $deadTime = null;
        $effectiveElapsed = $now - (float) $elapsedStart;
        $effectiveDiff = $totalDiff;

        if (
            $riseStartTs != -1
            && is_numeric($riseStartTemp)
            && ($_temperature - (float) $riseStartTemp) >= (0.8 * $minDiff)
            && ($now - (float) $riseStartTs) > 0
        ) {
            $deadTime = max(0.0, (float) $riseStartTs - (float) $elapsedStart);
            $effectiveElapsed = $now - (float) $riseStartTs;
            $effectiveDiff = $_temperature - (float) $riseStartTemp;
        }

        if ($effectiveElapsed <= 0 || $effectiveDiff <= 0) {
            return;
        }

        $secondsPerDegree = round($effectiveElapsed / $effectiveDiff, 1);
        $extLabel = ($avgExtTemp !== null) ? $avgExtTemp . '°C' : 'N/A';
        $deadLabel = ($deadTime !== null) ? ' - Inertie : ' . round($deadTime) . ' s' : '';

        if ($tainted) {
            if ((int) $this->getConfiguration('auto_learn_spd', 0) === 1) {
                $this->setCache('learn_last_status', array(
                    'date' => date('d/m H:i'),
                    'accepted' => false,
                    'reason' => __('Cycle perturbé : ', __FILE__) . $taintReason,
                    'spd_raw' => $secondsPerDegree,
                    'spd_norm' => $secondsPerDegree,
                    't_ext' => $avgExtTemp,
                    'diff' => round($totalDiff, 2),
                    'dead_time' => ($deadTime !== null) ? round($deadTime) : null,
                ));
            }
            log::add(
                'chauffage',
                'info',
                $this->getHumanName() . ' : Mesure ignorée (' . $taintReason . ') - ' . $secondsPerDegree . ' s/°C'
            );
            return;
        }

        log::add(
            'chauffage',
            'info',
            $this->getHumanName() . ' : Mesure T° Ext. moy. : ' . $extLabel . ' - Secondes par degré : ' . $secondsPerDegree . $deadLabel
        );
        $spdCmd = $this->getCmd(null, 'secondsPerDegree');
        if (is_object($spdCmd)) {
            $spdCmd->event($secondsPerDegree);
        }

        if ((int) $this->getConfiguration('auto_learn_spd', 0) === 1) {
            $avgIntTemp = ($startTempFloat + $_temperature) / 2.0;
            $this->autoLearnSecondsPerDegree($secondsPerDegree, $avgIntTemp, $avgExtTemp, $totalDiff, $deadTime);
        }
    }

    /**
     * Ajuste progressivement secondes_par_degre et temps_inertie avec :
     * - normalisation par T° int./ext. moyennes
     * - filtrage anti-aberrations (±50% après 3 cycles)
     * - taux d'apprentissage adaptatif pondéré par l'amplitude de montée
     * - stockage dans l'historique glissant des 20 dernières mesures
     */
    private function autoLearnSecondsPerDegree(
        float $_measuredSpd,
        float $_avgIntTemp,
        ?float $_avgExtTemp,
        float $_totalDiff,
        ?float $_deadTime
    ): void {
        $referenceSpd = $_measuredSpd;
        $tempRef = $this->getNumericConfig('temp_sec_par_degre', 0);

        if ($_avgExtTemp !== null && $_avgIntTemp > $_avgExtTemp && $_avgIntTemp > $tempRef) {
            $ratio = ($_avgIntTemp - $tempRef) / ($_avgIntTemp - $_avgExtTemp);
            if ($ratio > 0.2 && $ratio < 5.0) {
                $referenceSpd = $_measuredSpd * $ratio;
            }
        }

        // Rejet des mesures hors plage absolue (60 s/°C .. 36000 s/°C)
        if ($referenceSpd < 60.0 || $referenceSpd > 36000.0) {
            $this->setCache('learn_last_status', array(
                'date' => date('d/m H:i'),
                'accepted' => false,
                'reason' => __('Hors plage (60..36000 s/°C)', __FILE__),
                'spd_raw' => $_measuredSpd,
                'spd_norm' => round($referenceSpd, 1),
                't_ext' => $_avgExtTemp,
                'diff' => round($_totalDiff, 2),
                'dead_time' => ($_deadTime !== null) ? round($_deadTime) : null,
            ));
            log::add('chauffage', 'info', $this->getHumanName() . ' : Apprentissage rejeté (hors plage : ' . round($referenceSpd, 1) . ' s/°C)');
            return;
        }

        $learnCount = (int) $this->getCache('learn_count', 0);
        $currentSpd = $this->getNumericConfig('secondes_par_degre', 0);

        // Filtre anti-aberrations relatif (±50% une fois 3 cycles validés)
        if ($learnCount >= 3 && $currentSpd > 0) {
            $relDev = abs($referenceSpd - $currentSpd) / $currentSpd;
            if ($relDev > 0.5) {
                $this->setCache('learn_last_status', array(
                    'date' => date('d/m H:i'),
                    'accepted' => false,
                    'reason' => __('Écart > 50% (aberrant)', __FILE__),
                    'spd_raw' => $_measuredSpd,
                    'spd_norm' => round($referenceSpd, 1),
                    't_ext' => $_avgExtTemp,
                    'diff' => round($_totalDiff, 2),
                    'dead_time' => ($_deadTime !== null) ? round($_deadTime) : null,
                ));
                log::add(
                    'chauffage',
                    'info',
                    $this->getHumanName() . ' : Apprentissage rejeté (écart > 50% : ' . round($referenceSpd, 1) . ' vs ' . $currentSpd . ' s/°C)'
                );
                return;
            }
        }

        // Taux d'apprentissage adaptatif pondéré selon l'amplitude de montée
        $diffFactor = min(1.0, max(0.5, $_totalDiff / 3.0));
        if ($learnCount === 0 || $currentSpd <= 0) {
            $alpha = 1.0;
        } elseif ($learnCount < 8) {
            $alpha = (1.0 / ($learnCount + 1)) * $diffFactor;
        } else {
            $alpha = 0.12 * $diffFactor;
        }

        $updatedSpd = round($currentSpd * (1.0 - $alpha) + $referenceSpd * $alpha);
        $this->setConfiguration('secondes_par_degre', $updatedSpd);

        // Apprentissage du temps mort d'inertie si mesuré et cohérent (<= 1 h)
        if ($_deadTime !== null && $_deadTime >= 0.0 && $_deadTime <= 3600.0) {
            $currentDead = $this->getNumericConfig('temps_inertie', 0);
            $updatedDead = ($learnCount === 0 || $currentDead <= 0)
                ? round($_deadTime)
                : round($currentDead * (1.0 - $alpha) + $_deadTime * $alpha);
            $this->setConfiguration('temps_inertie', $updatedDead);
        }

        $this->save(true);

        // Historique glissant (20 derniers cycles) pour la régression linéaire 2 paramètres
        $samples = $this->getCache('learn_samples', array());
        if (!is_array($samples)) {
            $samples = array();
        }
        $samples[] = array(
            'ts' => time(),
            't_ext' => $_avgExtTemp,
            'spd_raw' => $_measuredSpd,
            'spd_norm' => round($referenceSpd, 1),
            'diff' => round($_totalDiff, 2),
            'dead_time' => ($_deadTime !== null) ? round($_deadTime) : null,
        );
        if (count($samples) > 20) {
            $samples = array_slice($samples, -20);
        }

        $learnCount++;
        $this->setCache('learn_samples', $samples);
        $this->setCache('learn_count', $learnCount);
        $this->setCache('learn_last_status', array(
            'date' => date('d/m H:i'),
            'accepted' => true,
            'reason' => __('Acceptée', __FILE__),
            'spd_raw' => $_measuredSpd,
            'spd_norm' => round($referenceSpd, 1),
            't_ext' => $_avgExtTemp,
            'diff' => round($_totalDiff, 2),
            'dead_time' => ($_deadTime !== null) ? round($_deadTime) : null,
        ));

        log::add(
            'chauffage',
            'info',
            $this->getHumanName() . ' : Apprentissage auto (#' . $learnCount . ', poids ' . round($alpha, 2) . ') : ' . $currentSpd . ' -> ' . $updatedSpd . ' s/°C'
        );
    }

    /**
     * Boucle de rétroaction sur l'erreur d'arrivée d'une anticipation calendrier :
     * corrige doucement secondes_par_degre si la température visée est atteinte trop tôt ou trop tard.
     */
    private function checkAnticipationFeedback(): void
    {
        $targetTs = (int) $this->getCache('anticipation_target_ts', 0);
        if ($targetTs <= 0) {
            return;
        }

        $targetTemp = $this->getCache('anticipation_target_temp', null);
        $tempCmd = $this->getCmd(null, 'temperature');
        $rawTemp = is_object($tempCmd) ? $tempCmd->execCmd() : '';
        $now = time();

        if (!is_numeric($targetTemp) || !is_numeric($rawTemp)) {
            if ($now >= $targetTs) {
                $this->setCache('anticipation_target_ts', 0);
            }
            return;
        }

        $currentTemp = (float) $rawTemp;
        $targetTempFloat = (float) $targetTemp;
        $reachedTs = (int) $this->getCache('anticipation_reached_ts', 0);

        // Enregistre l'instant où la température visée est atteinte avant l'heure cible
        if ($reachedTs === 0 && $currentTemp >= ($targetTempFloat - 0.1)) {
            $reachedTs = $now;
            $this->setCache('anticipation_reached_ts', $reachedTs);
        }

        if ($now < $targetTs) {
            return;
        }

        // L'heure cible est atteinte : évaluation et réinitialisation
        $initialDiff = (float) $this->getCache('anticipation_initial_diff', 1.0);
        $tainted = ((int) $this->getCache('learning_tainted', 0) === 1);
        $this->setCache('anticipation_target_ts', 0);
        $this->setCache('anticipation_reached_ts', 0);

        if ((int) $this->getConfiguration('auto_learn_spd', 0) !== 1 || $tainted) {
            return;
        }

        $currentSpd = $this->getNumericConfig('secondes_par_degre', 0);
        if ($currentSpd <= 0) {
            return;
        }

        $deltaSpd = 0.0;
        $feedbackLabel = '';

        if ($reachedTs > 0 && ($targetTs - $reachedTs) >= 300) {
            // Arrivé >= 5 minutes trop tôt : diminuer doucement (plafonné à -15%)
            $earlySec = $targetTs - $reachedTs;
            $deltaSpd = -min(0.15 * $currentSpd, ($earlySec / max(1.0, $initialDiff)) * 0.25);
            $feedbackLabel = __('Arrivée trop tôt', __FILE__) . ' (' . round($earlySec / 60) . ' min)';
        } elseif ($reachedTs === 0 && $currentTemp < ($targetTempFloat - 0.3)) {
            // Encore sous la cible à l'heure prévue : augmenter doucement (plafonné à +15%)
            $missingDeg = $targetTempFloat - $currentTemp;
            $ratio = $missingDeg / max(0.5, $initialDiff);
            $deltaSpd = min(0.15 * $currentSpd, $currentSpd * $ratio * 0.25);
            $feedbackLabel = __('Arrivée trop tard', __FILE__) . ' (-' . round($missingDeg, 1) . ' °C)';
        }

        if (abs($deltaSpd) >= 10.0) {
            $updatedSpd = round(max(60.0, min(36000.0, $currentSpd + $deltaSpd)));
            $this->setConfiguration('secondes_par_degre', $updatedSpd);
            $this->save(true);
            $this->setCache('learn_last_status', array(
                'date' => date('d/m H:i'),
                'accepted' => true,
                'reason' => __('Rétroaction : ', __FILE__) . $feedbackLabel,
                'spd_raw' => $updatedSpd,
                'spd_norm' => $updatedSpd,
                't_ext' => $this->getExternalTemperature(),
                'diff' => round($initialDiff, 2),
                'dead_time' => null,
            ));
            log::add(
                'chauffage',
                'info',
                $this->getHumanName() . ' : Rétroaction anticipation (' . $feedbackLabel . ') : ' . $currentSpd . ' -> ' . $updatedSpd . ' s/°C'
            );
        }
    }

    /**
     * Vérifie si la sonde de température intérieure est muette au-delà du délai configuré.
     * En cas de sonde muette, coupe immédiatement la chauffe et crée une alerte Jeedom.
     */
    public function checkSensorWatchdog(): bool
    {
        $maxDelayMin = $this->getNumericConfig('delai_sonde_muette', 0);
        if ($maxDelayMin <= 0) {
            if ((int) $this->getCache('sensor_mute', 0) === 1) {
                $this->setCache('sensor_mute', 0);
                $this->setCache('sensor_mute_alerted', 0);
            }
            $this->updateBinaryCmd('sensorAlert', 0);
            return false;
        }

        $cmdIds = self::extractCmdIds((string) $this->getConfiguration('temperature_interieure', ''));
        if (empty($cmdIds)) {
            $this->updateBinaryCmd('sensorAlert', 0);
            return false;
        }

        $now = time();
        $maxDelaySec = $maxDelayMin * 60;
        $isMute = false;

        foreach ($cmdIds as $cmdId) {
            $srcCmd = cmd::byId($cmdId);
            if (!is_object($srcCmd)) {
                continue;
            }
            $dateStr = $srcCmd->getCollectDate();
            if (empty($dateStr)) {
                $dateStr = $srcCmd->getValueDate();
            }
            if (empty($dateStr)) {
                continue;
            }
            $ts = strtotime($dateStr);
            if ($ts !== false && ($now - $ts) > $maxDelaySec) {
                $isMute = true;
                break;
            }
        }

        if ($isMute) {
            $this->setCache('sensor_mute', 1);
            $this->updateBinaryCmd('sensorAlert', 1);
            $this->invalidateLearningCycle(__('sonde muette', __FILE__));
            $this->pasDeChauffe(true);
            if ((int) $this->getCache('sensor_mute_alerted', 0) === 0) {
                $this->setCache('sensor_mute_alerted', 1);
                $msg = $this->getHumanName() . ' : ' . __('Sonde de température muette depuis plus de ', __FILE__) . (int) $maxDelayMin . __(' min. Chauffage coupé par sécurité.', __FILE__);
                log::add('chauffage', 'error', $msg);
                message::add('chauffage', $msg, '', 'sensor_mute_' . $this->getId());
            }
            return true;
        }

        $this->updateBinaryCmd('sensorAlert', 0);
        if ((int) $this->getCache('sensor_mute', 0) === 1) {
            $this->setCache('sensor_mute', 0);
            $this->setCache('sensor_mute_alerted', 0);
            log::add('chauffage', 'info', $this->getHumanName() . ' : Sonde de température de nouveau active, reprise de la régulation');
        }

        return false;
    }

    /**
     * Vérifie l'état des capteurs d'ouverture configurés et gère la pause/reprise
     * avec temporisations avant coupure et avant reprise.
     */
    public function checkOpenings(): bool
    {
        $openings = $this->getConfiguration('ouvertures_conf');
        if (!is_array($openings) || empty($openings)) {
            if ((int) $this->getCache('window_pause', 0) === 1) {
                $this->setCache('window_pause', 0);
                $this->setCache('opening_since', -1);
                $this->setCache('closing_since', -1);
            }
            $this->updateBinaryCmd('openingState', 0);
            return false;
        }

        $isAnyOpen = false;
        foreach ($openings as $opening) {
            if (!isset($opening['cmd']) || trim((string) $opening['cmd']) === '') {
                continue;
            }
            $val = jeedom::evaluateExpression($opening['cmd']);
            if (!is_numeric($val)) {
                continue;
            }
            $invert = !empty($opening['invert']) && (int) $opening['invert'] === 1;
            $opened = $invert ? ((int) $val === 0) : ((int) $val !== 0);
            if ($opened) {
                $isAnyOpen = true;
                break;
            }
        }

        $this->updateBinaryCmd('openingState', $isAnyOpen ? 1 : 0);

        $now = time();
        $delayStopSec = $this->getNumericConfig('ouverture_delai_arret', 0) * 60;
        $delayResumeSec = $this->getNumericConfig('ouverture_delai_reprise', 0) * 60;
        $wasPaused = ((int) $this->getCache('window_pause', 0) === 1);

        if ($isAnyOpen) {
            $this->markLearningTainted(__('ouverture détectée', __FILE__));
            $this->setCache('closing_since', -1);
            $openingSince = (int) $this->getCache('opening_since', -1);
            if ($openingSince <= 0) {
                $openingSince = $now;
                $this->setCache('opening_since', $openingSince);
            }

            if (!$wasPaused && ($now - $openingSince) >= $delayStopSec) {
                $this->setCache('window_pause', 1);
                $this->invalidateLearningCycle(__('pause ouverture', __FILE__));
                log::add('chauffage', 'info', $this->getHumanName() . ' : Pause chauffage (ouverture détectée)');
                $this->pasDeChauffe(true);
                return true;
            }
            return $wasPaused;
        }

        // Toutes les ouvertures sont fermées
        $this->setCache('opening_since', -1);
        if (!$wasPaused) {
            $this->setCache('closing_since', -1);
            return false;
        }

        $closingSince = (int) $this->getCache('closing_since', -1);
        if ($closingSince <= 0) {
            $closingSince = $now;
            $this->setCache('closing_since', $closingSince);
        }

        if (($now - $closingSince) >= $delayResumeSec) {
            $this->setCache('window_pause', 0);
            $this->setCache('closing_since', -1);
            log::add('chauffage', 'info', $this->getHumanName() . ' : Reprise chauffage (ouvertures fermées)');
            $this->temperature();
            return false;
        }

        return true;
    }

    /**
     * Incrémente le temps de chauffe journalier (appelé toutes les minutes par cron).
     */
    private function updateDailyHeatingTime(): void
    {
        $today = date('Y-m-d');
        $savedDate = (string) $this->getCache('heating_time_date', '');
        $heatingMinutes = (int) $this->getCache('heating_time_min', 0);
        $changed = false;

        if ($savedDate !== $today) {
            $heatingMinutes = 0;
            $this->setCache('heating_time_date', $today);
            $this->setCache('heating_time_min', 0);
            $changed = true;
        }

        $modeCmd = $this->getCmd(null, 'mode');
        if (is_object($modeCmd) && $modeCmd->execCmd() === self::MODE_CHAUFFE) {
            $heatingMinutes++;
            $this->setCache('heating_time_min', $heatingMinutes);
            $changed = true;
        }

        if ($changed) {
            $heatingTimeCmd = $this->getCmd(null, 'heatingTime');
            if (is_object($heatingTimeCmd)) {
                $heatingTimeCmd->event($heatingMinutes);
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
        $this->setCache('anticipation_target_ts', 0);
        $this->setCache('anticipation_reached_ts', 0);

        $statusCmd = $this->getCmd(null, 'status');
        if (is_object($statusCmd)) {
            $statusCmd->event(self::STATUS_OFF);
        }
        $this->actionsConsignesOff();
        $this->pasDeChauffe(true);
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

    // Sur événement changement de la température extérieure
    public static function onExternalTemperature($_options): void
    {
        if (!isset($_options['chauffage_id'])) {
            return;
        }
        $chauffage = chauffage::byId($_options['chauffage_id']);
        if (!is_object($chauffage) || $chauffage->getIsEnable() != 1) {
            return;
        }
        $chauffage->refreshExternalTemperature();
    }

    // Sur événement changement d'un capteur d'ouverture
    public static function onOpening($_options): void
    {
        if (!isset($_options['chauffage_id'])) {
            return;
        }
        $chauffage = chauffage::byId($_options['chauffage_id']);
        if (!is_object($chauffage) || $chauffage->getIsEnable() != 1) {
            return;
        }
        $chauffage->checkOpenings();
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

        // Détection du décollage (+0,2 °C) pour mesurer le temps mort d'inertie
        $modeCmd = $this->getCmd(null, 'mode');
        if (is_object($modeCmd) && $modeCmd->execCmd() === self::MODE_CHAUFFE) {
            if ($this->getCache('elapsed', -1) != -1 && $this->getCache('rise_start_ts', -1) == -1) {
                $startTemp = $this->getCache('temperature', $temperature);
                if (is_numeric($startTemp) && ($temperature - (float) $startTemp) >= 0.2) {
                    $this->setCache('rise_start_ts', microtime(true));
                    $this->setCache('rise_start_temp', $temperature);
                }
            }
        }

        // Enregistrement immédiat de l'heure d'atteinte si une anticipation est suivie
        $targetTs = (int) $this->getCache('anticipation_target_ts', 0);
        if ($targetTs > 0 && (int) $this->getCache('anticipation_reached_ts', 0) === 0) {
            $targetTemp = $this->getCache('anticipation_target_temp', null);
            if (is_numeric($targetTemp) && $temperature >= ((float) $targetTemp - 0.1)) {
                $this->setCache('anticipation_reached_ts', time());
            }
        }

        // Vérification watchdog sonde muette et pause ouverture
        if ($this->checkSensorWatchdog() || (int) $this->getCache('window_pause', 0) === 1) {
            return;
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
            $stopped = $this->pasDeChauffe();
            if ($stopped) {
                $this->recordSecondsPerDegree($temperature, $this->getExternalTemperature());
        $this->setCache('anticipation_target_ts', 0);
        $this->setCache('anticipation_reached_ts', 0);
            }
        } elseif ($this->getCache('short_cycle_wait', '') !== '') {
            $this->setCache('short_cycle_wait', '');
            $this->refreshWidget();
        }
    }

    // On chauffe
    public function chauffe(bool $_force = false): bool
    {
        if ((int) $this->getCache('sensor_mute', 0) === 1 || (int) $this->getCache('window_pause', 0) === 1) {
            return false;
        }

        $modeCmd = $this->getCmd(null, 'mode');
        if (!is_object($modeCmd) || $modeCmd->execCmd() === self::MODE_CHAUFFE) {
            return false;
        }

        // Protection anti-court-cycle (durée minimale d'arrêt)
        if (!$_force) {
            $minStopMin = $this->getNumericConfig('duree_min_arret', 0);
            if ($minStopMin > 0) {
                $lastStop = (int) $this->getCache('last_chauffe_stop', 0);
                if ($lastStop > 0 && (time() - $lastStop) < ($minStopMin * 60)) {
                    if ($this->getCache('short_cycle_wait', '') !== 'start') {
                        $this->setCache('short_cycle_wait', 'start');
                        $this->refreshWidget();
                    }
                    log::add('chauffage', 'debug', $this->getHumanName() . ' : Démarrage différé (anti-court-cycle arrêt)');
                    return false;
                }
            }
        }

        $hadWait = ($this->getCache('short_cycle_wait', '') !== '');
        $this->setCache('short_cycle_wait', '');
        $modeCmd->event(self::MODE_CHAUFFE);
        $this->actionsChauffage();
        $this->setCache('retries', max(0, (int) $this->getNumericConfig('nombre_essais', 1)));
        $this->setCache('elapsed', microtime(true));
        $this->setCache('rise_start_ts', -1);
        $this->setCache('learning_tainted', 0);
        $this->setCache('learning_taint_reason', '');
        $this->setCache('ext_temperature_start', $this->getExternalTemperature());
        $this->setCache('last_chauffe_start', time());

        $tempCmd = $this->getCmd(null, 'temperature');
        if (is_object($tempCmd)) {
            $startTemp = $tempCmd->execCmd();
            $this->setCache('temperature', $startTemp);
            $this->setCache('rise_start_temp', $startTemp);
        }
        if ($hadWait) {
            $this->refreshWidget();
        }
        log::add('chauffage', 'info', $this->getHumanName() . ' : Chauffage On');
        return true;
    }

    // On exécute les actions chauffage
    public function actionsChauffage(): void
    {
        $this->executeActions('chf_oui_conf');
    }

    // On ne chauffe plus
    public function pasDeChauffe(bool $_force = false): bool
    {
        $modeCmd = $this->getCmd(null, 'mode');
        if (!is_object($modeCmd) || $modeCmd->execCmd() === self::MODE_STOPPE) {
            return false;
        }

        // Protection anti-court-cycle (durée minimale de chauffe)
        if (!$_force) {
            $minRunMin = $this->getNumericConfig('duree_min_chauffe', 0);
            if ($minRunMin > 0) {
                $lastStart = (int) $this->getCache('last_chauffe_start', 0);
                if ($lastStart > 0 && (time() - $lastStart) < ($minRunMin * 60)) {
                    $this->markLearningTainted(__('arrêt différé anti-court-cycle', __FILE__));
                    if ($this->getCache('short_cycle_wait', '') !== 'stop') {
                        $this->setCache('short_cycle_wait', 'stop');
                        $this->refreshWidget();
                    }
                    log::add('chauffage', 'debug', $this->getHumanName() . ' : Arrêt différé (anti-court-cycle chauffe)');
                    return false;
                }
            }
        }

        if ($_force) {
            $this->setCache('elapsed', -1);
            $this->setCache('rise_start_ts', -1);
        }

        $hadWait = ($this->getCache('short_cycle_wait', '') !== '');
        $this->setCache('short_cycle_wait', '');
        $modeCmd->event(self::MODE_STOPPE);
        $this->actionsPasDeChauffage();
        $this->setCache('retries', max(0, (int) $this->getNumericConfig('nombre_essais', 1)));
        $this->setCache('last_chauffe_stop', time());
        if ($hadWait) {
            $this->refreshWidget();
        }
        log::add('chauffage', 'info', $this->getHumanName() . ' : Chauffage Off');
        return true;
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
            $tempExterieure = $chauffage->refreshExternalTemperature();

            // Watchdog sonde muette & gestion des ouvertures
            $isMute = $chauffage->checkSensorWatchdog();
            $isPausedByOpening = $chauffage->checkOpenings();

            // Statistiques temps de chauffe journalier & rétroaction d'anticipation
            $chauffage->updateDailyHeatingTime();
            $chauffage->checkAnticipationFeedback();

            // Répétition des ordres (fiabilisation radio)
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

            // Réévaluation si une protection anti-court-cycle est configurée (bascule différée)
            if (
                !$isMute
                && !$isPausedByOpening
                && ($chauffage->getNumericConfig('duree_min_chauffe', 0) > 0 || $chauffage->getNumericConfig('duree_min_arret', 0) > 0)
            ) {
                $statusCmd = $chauffage->getCmd(null, 'status');
                if (is_object($statusCmd) && $statusCmd->execCmd() === self::STATUS_ON) {
                    $chauffage->temperature();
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

            $nextTime = strtotime($nextState['date']);
            if ($nextTime === false) {
                continue;
            }

            $secondesParDegreConfig = $chauffage->getNumericConfig('secondes_par_degre', 0);
            $statusCmd = $chauffage->getCmd(null, 'status');
            $isOff = !is_object($statusCmd) || $statusCmd->execCmd() !== self::STATUS_ON;

            if ($secondesParDegreConfig > 0 && $isOff && !$isMute && !$isPausedByOpening) {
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
                $diffTemp = max(0.0, $temperatureVisee - $temperature);

                $secondesParDegre = $chauffage->estimateSecondsPerDegree($tempExterieure, $temperatureVisee);
                $deadTimeSec = $chauffage->getNumericConfig('temps_inertie', 0);
                $anticipation = ($diffTemp > 0) ? ($deadTimeSec + $secondesParDegre * $diffTemp) : 0.0;

                // Plafonnement par l'anticipation maximale configurée
                $maxAnticipationMin = $chauffage->getNumericConfig('anticipation_max', 180);
                if ($maxAnticipationMin > 0) {
                    $anticipation = min($anticipation, $maxAnticipationMin * 60.0);
                }

                $anticipatedTime = max(time(), $nextTime - (int) round($anticipation));

                if (is_object($nextOnDateCmd)) {
                    $formattedNext = self::formatNextOnDate($anticipatedTime);
                    if ($nextOnDateCmd->execCmd() !== $formattedNext) {
                        $nextOnDateCmd->event($formattedNext);
                    }
                }

                if ($diffTemp > 0 && $diffTime <= $anticipation) {
                    $chauffage->setCache('anticipation_target_ts', $nextTime);
                    $chauffage->setCache('anticipation_target_temp', $temperatureVisee);
                    $chauffage->setCache('anticipation_reached_ts', 0);
                    $chauffage->setCache('anticipation_initial_diff', $diffTemp);
                    $chauffage->setCache('anticipation_t_ext', $tempExterieure);

                    $chauffage->on();
                    // Force la chauffe si la température actuelle se trouve dans la bande morte d'hystérésis
                    if ($temperature < $temperatureVisee) {
                        $chauffage->chauffe();
                    }
                    $extLabel = ($tempExterieure !== null) ? $tempExterieure . '°C' : 'N/A';
                    log::add(
                        'chauffage',
                        'info',
                        $chauffage->getHumanName() . ' : Anticipation déclenchée (' . round($anticipation / 60) . ' min, T° Ext. : ' . $extLabel . ', ' . round($secondesParDegre, 1) . ' s/°C, inertie : ' . round($deadTimeSec) . ' s)'
                    );
                }
            } else {
                if (is_object($nextOnDateCmd)) {
                    $formattedNext = self::formatNextOnDate($nextTime);
                    if ($nextOnDateCmd->execCmd() !== $formattedNext) {
                        $nextOnDateCmd->event($formattedNext);
                    }
                }
            }
        }
    }

    /**
     * Normalise et sécurise les paramètres numériques avant sauvegarde.
     */
    public function preSave()
    {
        $minRaw = $this->getConfiguration('consigne_min', '');
        $maxRaw = $this->getConfiguration('consigne_max', '');
        if ($minRaw !== '' && $maxRaw !== '' && is_numeric($minRaw) && is_numeric($maxRaw) && (float) $minRaw > (float) $maxRaw) {
            $this->setConfiguration('consigne_min', (float) $maxRaw);
            $this->setConfiguration('consigne_max', (float) $minRaw);
        }

        $nonNegativeKeys = array(
            'hysteresis_min',
            'hysteresis_max',
            'nombre_essais',
            'secondes_par_degre',
            'temps_inertie',
            'anticipation_max',
            'delai_sonde_muette',
            'duree_min_chauffe',
            'duree_min_arret',
            'ouverture_delai_arret',
            'ouverture_delai_reprise',
        );
        foreach ($nonNegativeKeys as $key) {
            $val = $this->getConfiguration($key, '');
            if ($val !== '' && is_numeric($val) && (float) $val < 0) {
                $this->setConfiguration($key, 0);
            }
        }

        $stepRaw = $this->getConfiguration('step_consigne', '');
        if ($stepRaw !== '' && (!is_numeric($stepRaw) || (float) $stepRaw <= 0)) {
            $this->setConfiguration('step_consigne', 0.5);
        }

        $minDiffRaw = $this->getConfiguration('learn_min_diff', '');
        if ($minDiffRaw !== '') {
            if (!is_numeric($minDiffRaw) || (float) $minDiffRaw < 0.5) {
                $this->setConfiguration('learn_min_diff', 0.5);
            } elseif ((float) $minDiffRaw > 10.0) {
                $this->setConfiguration('learn_min_diff', 10.0);
            }
        }
    }

    /**
     * Crée ou met à jour un listener pour une fonction donnée, ou le supprime si aucun événement.
     *
     * @param string[] $_events
     */
    private function syncListener(string $_function, array $_events): void
    {
        $listener = listener::byClassAndFunction('chauffage', $_function, array('chauffage_id' => intval($this->getId())));
        if ($this->getIsEnable() == 1 && !empty($_events)) {
            if (!is_object($listener)) {
                $listener = new listener();
            }
            $listener->setClass('chauffage');
            $listener->setFunction($_function);
            $listener->setOption(array('chauffage_id' => intval($this->getId())));
            $listener->emptyEvent();
            foreach (array_unique($_events) as $eventId) {
                $listener->addEvent($eventId);
            }
            $listener->save();
        } elseif (is_object($listener)) {
            $listener->remove();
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
            $consigne->setOrder(1);
        }
        $consigne->setEqLogic_id($this->getId());
        $consigne->setType('info');
        $consigne->setSubType('numeric');
        $consigne->setLogicalId('consigne');
        if ($consigne->getGeneric_type() == '') {
            $consigne->setGeneric_type('THERMOSTAT_SETPOINT');
        }
        $consigne->setConfiguration('minValue', $minConsigne);
        $consigne->setConfiguration('maxValue', $maxConsigne);
        $consigne->save();
        $currentConsigne = $consigne->execCmd();
        if ($isNewConsigne || !is_numeric($currentConsigne)) {
            $consigne->event(max($minConsigne, min($maxConsigne, 19.0)));
        } elseif ((float) $currentConsigne < $minConsigne || (float) $currentConsigne > $maxConsigne) {
            $consigne->event(max($minConsigne, min($maxConsigne, (float) $currentConsigne)));
        }

        // Thermostat
        $thermostat = $this->getCmd(null, 'thermostat');
        $isNew = !is_object($thermostat);
        if ($isNew) {
            $thermostat = new chauffageCmd();
            $thermostat->setUnite('°C');
            $thermostat->setName(__('Thermostat', __FILE__));
            $thermostat->setIsVisible(1);
            $thermostat->setIsHistorized(0);
            $thermostat->setOrder(2);
        }
        $thermostat->setEqLogic_id($this->getId());
        $thermostat->setType('action');
        $thermostat->setSubType('slider');
        $thermostat->setLogicalId('thermostat');
        $thermostat->setValue($consigne->getId());
        if ($thermostat->getGeneric_type() == '') {
            $thermostat->setGeneric_type('THERMOSTAT_SET_SETPOINT');
        }
        $thermostat->setConfiguration('minValue', $minConsigne);
        $thermostat->setConfiguration('maxValue', $maxConsigne);
        $thermostat->save();

        // Statut Chauffage
        $status = $this->getCmd(null, 'status');
        $isNewStatus = !is_object($status);
        if ($isNewStatus) {
            $status = new chauffageCmd();
            $status->setName(__('Statut', __FILE__));
            $status->setIsVisible(1);
            $status->setIsHistorized(0);
            $status->setOrder(3);
        }
        $status->setEqLogic_id($this->getId());
        $status->setLogicalId('status');
        $status->setType('info');
        $status->setSubType('string');
        if ($status->getGeneric_type() == '') {
            $status->setGeneric_type('THERMOSTAT_MODE');
        }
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
            $statusOn->setOrder(4);
        }
        $statusOn->setEqLogic_id($this->getId());
        $statusOn->setType('action');
        $statusOn->setSubType('other');
        $statusOn->setLogicalId('status_on');
        $statusOn->setValue($status->getId());
        if ($statusOn->getGeneric_type() == '') {
            $statusOn->setGeneric_type('THERMOSTAT_SET_MODE');
        }
        $statusOn->save();

        $statusOff = $this->getCmd(null, 'status_off');
        if (!is_object($statusOff)) {
            $statusOff = new chauffageCmd();
            $statusOff->setName(__('Statut Off', __FILE__));
            $statusOff->setIsVisible(1);
            $statusOff->setIsHistorized(0);
            $statusOff->setOrder(5);
        }
        $statusOff->setEqLogic_id($this->getId());
        $statusOff->setType('action');
        $statusOff->setSubType('other');
        $statusOff->setLogicalId('status_off');
        $statusOff->setValue($status->getId());
        if ($statusOff->getGeneric_type() == '') {
            $statusOff->setGeneric_type('THERMOSTAT_SET_MODE');
        }
        $statusOff->save();

        $temperature = $this->getCmd(null, 'temperature');
        if (!is_object($temperature)) {
            $temperature = new chauffageCmd();
            $temperature->setName(__('Température', __FILE__));
            $temperature->setIsVisible(1);
            $temperature->setIsHistorized(0);
            $temperature->setOrder(6);
        }
        $temperature->setEqLogic_id($this->getId());
        $temperature->setType('info');
        $temperature->setSubType('numeric');
        $temperature->setLogicalId('temperature');
        $temperature->setUnite('°C');
        if ($temperature->getGeneric_type() == '') {
            $temperature->setGeneric_type('THERMOSTAT_TEMPERATURE');
        }
        $temperature->save();

        $extTemperature = $this->getCmd(null, 'extTemperature');
        if (!is_object($extTemperature)) {
            $extTemperature = new chauffageCmd();
            $extTemperature->setName(__('Température extérieure', __FILE__));
            $extTemperature->setIsVisible(1);
            $extTemperature->setIsHistorized(0);
            $extTemperature->setOrder(7);
        }
        $extTemperature->setEqLogic_id($this->getId());
        $extTemperature->setType('info');
        $extTemperature->setSubType('numeric');
        $extTemperature->setLogicalId('extTemperature');
        $extTemperature->setUnite('°C');
        if ($extTemperature->getGeneric_type() == '') {
            $extTemperature->setGeneric_type('THERMOSTAT_TEMPERATURE_OUTSIDE');
        }
        $extTemperature->save();

        // Mode chauffage
        $mode = $this->getCmd(null, 'mode');
        $isNewMode = !is_object($mode);
        if ($isNewMode) {
            $mode = new chauffageCmd();
            $mode->setName(__('Mode', __FILE__));
            $mode->setIsVisible(1);
            $mode->setIsHistorized(0);
            $mode->setOrder(8);
        }
        $mode->setEqLogic_id($this->getId());
        $mode->setLogicalId('mode');
        $mode->setType('info');
        $mode->setSubType('string');
        if ($mode->getGeneric_type() == '') {
            $mode->setGeneric_type('THERMOSTAT_STATE_NAME');
        }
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
            $nextOnState->setOrder(9);
        }
        $nextOnState->setEqLogic_id($this->getId());
        $nextOnState->setLogicalId('nextOnDate');
        $nextOnState->setType('info');
        $nextOnState->setSubType('string');
        $nextOnState->save();

        // Secondes par degré mesurées
        $secondsPerDegree = $this->getCmd(null, 'secondsPerDegree');
        if (!is_object($secondsPerDegree)) {
            $secondsPerDegree = new chauffageCmd();
            $secondsPerDegree->setName(__('Secondes par degré', __FILE__));
            $secondsPerDegree->setIsVisible(1);
            $secondsPerDegree->setIsHistorized(0);
            $secondsPerDegree->setUnite('s/°C');
            $secondsPerDegree->setOrder(10);
        }
        $secondsPerDegree->setEqLogic_id($this->getId());
        $secondsPerDegree->setType('info');
        $secondsPerDegree->setSubType('numeric');
        $secondsPerDegree->setLogicalId('secondsPerDegree');
        $secondsPerDegree->save();

        // Temps de chauffe du jour
        $heatingTime = $this->getCmd(null, 'heatingTime');
        $isNewHeatingTime = !is_object($heatingTime);
        if ($isNewHeatingTime) {
            $heatingTime = new chauffageCmd();
            $heatingTime->setName(__('Temps de chauffe du jour', __FILE__));
            $heatingTime->setIsVisible(1);
            $heatingTime->setIsHistorized(0);
            $heatingTime->setUnite('min');
            $heatingTime->setOrder(11);
        }
        $heatingTime->setEqLogic_id($this->getId());
        $heatingTime->setType('info');
        $heatingTime->setSubType('numeric');
        $heatingTime->setLogicalId('heatingTime');
        $heatingTime->save();
        if ($isNewHeatingTime || !is_numeric($heatingTime->execCmd())) {
            $heatingTime->event(0);
        }

        // Ouverture active
        $openingState = $this->getCmd(null, 'openingState');
        $isNewOpeningState = !is_object($openingState);
        if ($isNewOpeningState) {
            $openingState = new chauffageCmd();
            $openingState->setName(__('Ouverture active', __FILE__));
            $openingState->setIsVisible(1);
            $openingState->setIsHistorized(0);
            $openingState->setOrder(12);
        }
        $openingState->setEqLogic_id($this->getId());
        $openingState->setType('info');
        $openingState->setSubType('binary');
        $openingState->setLogicalId('openingState');
        if ($openingState->getGeneric_type() == '') {
            $openingState->setGeneric_type('OPENING');
        }
        $openingState->save();
        if ($isNewOpeningState || !is_numeric($openingState->execCmd())) {
            $openingState->event(0);
        }

        // Alerte sonde muette
        $sensorAlert = $this->getCmd(null, 'sensorAlert');
        $isNewSensorAlert = !is_object($sensorAlert);
        if ($isNewSensorAlert) {
            $sensorAlert = new chauffageCmd();
            $sensorAlert->setName(__('Alerte sonde muette', __FILE__));
            $sensorAlert->setIsVisible(1);
            $sensorAlert->setIsHistorized(0);
            $sensorAlert->setOrder(13);
        }
        $sensorAlert->setEqLogic_id($this->getId());
        $sensorAlert->setType('info');
        $sensorAlert->setSubType('binary');
        $sensorAlert->setLogicalId('sensorAlert');
        if ($sensorAlert->getGeneric_type() == '') {
            $sensorAlert->setGeneric_type('GENERIC_INFO');
        }
        $sensorAlert->save();
        if ($isNewSensorAlert || !is_numeric($sensorAlert->execCmd())) {
            $sensorAlert->event(0);
        }

        // Coupe la chauffe par sécurité si l'équipement est désactivé
        if ($this->getIsEnable() != 1) {
            $this->pasDeChauffe(true);
        }

        // Synchronisation des listeners (température intérieure + consigne, température extérieure, ouvertures)
        $tempEvents = self::extractCmdIds((string) $this->getConfiguration('temperature_interieure', ''));
        $tempEvents[] = (string) $consigne->getId();
        $this->syncListener('onTemperature', $tempEvents);

        $extEvents = self::extractCmdIds((string) $this->getConfiguration('temperature_exterieure', ''));
        $this->syncListener('onExternalTemperature', $extEvents);

        $openingEvents = array();
        $openings = $this->getConfiguration('ouvertures_conf');
        if (is_array($openings)) {
            foreach ($openings as $opening) {
                if (!empty($opening['cmd'])) {
                    $openingEvents = array_merge($openingEvents, self::extractCmdIds((string) $opening['cmd']));
                }
            }
        }
        $this->syncListener('onOpening', $openingEvents);

        // Rafraîchissement immédiat des valeurs si actif
        if ($this->getIsEnable() == 1) {
            $this->refreshExternalTemperature();
            $this->checkOpenings();
            $this->temperature();
        }
    }

    // Fonction exécutée automatiquement avant la suppression de l'équipement
    public function preRemove()
    {
        foreach (array('onTemperature', 'onExternalTemperature', 'onOpening') as $fn) {
            $listener = listener::byClassAndFunction('chauffage', $fn, array('chauffage_id' => intval($this->getId())));
            if (is_object($listener)) {
                $listener->remove();
            }
        }
    }

    // Permet de modifier l'affichage du widget (template unifié dashboard + mobile)
    public function toHtml($_version = 'dashboard')
    {
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        $version = jeedom::versionAlias($_version);
        $replace['#version#'] = $version;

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
        $replace['#stepConsigne#'] = $this->getNumericConfig('step_consigne', 0.5);

        $obj = $this->getCmd(null, 'thermostat');
        $replace['#idThermostat#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'nextOnDate');
        $replace['#nextOnDate#'] = is_object($obj) ? $obj->execCmd() : '';
        $replace['#idNextOnDate#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'heatingTime');
        $replace['#heatingTime#'] = is_object($obj) ? $obj->execCmd() : '0';
        $replace['#idHeatingTime#'] = is_object($obj) ? $obj->getId() : '';
        $replace['#showHeatingTime#'] = ((int) $this->getConfiguration('show_heating_time', 1) === 1) ? '1' : '0';

        $obj = $this->getCmd(null, 'openingState');
        $replace['#openingState#'] = is_object($obj) ? (int) $obj->execCmd() : 0;
        $replace['#idOpeningState#'] = is_object($obj) ? $obj->getId() : '';

        $obj = $this->getCmd(null, 'sensorAlert');
        $replace['#sensorAlert#'] = is_object($obj) ? (int) $obj->execCmd() : 0;
        $replace['#idSensorAlert#'] = is_object($obj) ? $obj->getId() : '';

        $replace['#shortCycleWait#'] = (string) $this->getCache('short_cycle_wait', '');

        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', 'dashboard', 'chauffage_display', 'chauffage')));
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
                $min = $eqLogic->getNumericConfig('consigne_min', 10);
                $max = $eqLogic->getNumericConfig('consigne_max', 30);
                if ($min > $max) {
                    $tmp = $min;
                    $min = $max;
                    $max = $tmp;
                }
                $value = max($min, min($max, $value));

                $consigneCmd = $eqLogic->getCmd(null, 'consigne');
                if (is_object($consigneCmd)) {
                    $consigneCmd->event($value);
                }
                break;
        }
    }
}
