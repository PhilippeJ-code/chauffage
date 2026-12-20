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

if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$eqLogics = chauffage::byType('chauffage');

$formatDuration = static function (int $minutes): string {
    if ($minutes <= 0) {
        return '0 min';
    }
    $hours = intdiv($minutes, 60);
    $mins = $minutes % 60;
    if ($hours > 0) {
        return $hours . 'h' . str_pad((string) $mins, 2, '0', STR_PAD_LEFT);
    }
    return $mins . ' min';
};
?>

<table class="table table-condensed tablesorter" id="table_healthChauffage">
  <thead>
    <tr>
      <th>{{Équipement}}</th>
      <th>{{Statut / Mode}}</th>
      <th>{{Températures}}</th>
      <th>{{Sonde intérieure}}</th>
      <th>{{Ouvertures}}</th>
      <th>{{Anti-court-cycle}}</th>
      <th>{{Chauffe du jour}}</th>
      <th>{{Anticipation}}</th>
      <th>{{Apprentissage}}</th>
      <th>{{Listeners}}</th>
    </tr>
  </thead>
  <tbody>
    <?php
    if (empty($eqLogics)) {
        echo '<tr><td colspan="10" class="text-center">{{Aucun équipement Chauffage configuré}}</td></tr>';
    } else {
        foreach ($eqLogics as $eqLogic) {
            $info = $eqLogic->getHealthInfo();

            // Équipement + actif/inactif
            $enableBadge = $info['isEnable']
                ? '<span class="label label-success">{{Actif}}</span>'
                : '<span class="label label-default">{{Inactif}}</span>';

            // Statut + Mode
            $statusBadge = ($info['status'] === chauffage::STATUS_ON)
                ? '<span class="label label-info">On</span>'
                : '<span class="label label-default">Off</span>';
            $modeBadge = ($info['mode'] === chauffage::MODE_CHAUFFE)
                ? '<span class="label label-warning"><i class="fas fa-fire"></i> ' . htmlspecialchars($info['mode'], ENT_QUOTES, 'UTF-8') . '</span>'
                : '<span class="label label-default">' . htmlspecialchars($info['mode'], ENT_QUOTES, 'UTF-8') . '</span>';

            // Températures
            $tempInt = is_numeric($info['temperature']) ? round((float) $info['temperature'], 1) . ' °C' : '--';
            $tempCons = is_numeric($info['consigne']) ? round((float) $info['consigne'], 1) . ' °C' : '--';
            $tempExt = is_numeric($info['extTemperature']) ? round((float) $info['extTemperature'], 1) . ' °C' : '--';
            $tempsHtml = 'Int. : <strong>' . $tempInt . '</strong> / Cons. : <strong>' . $tempCons . '</strong><br><small>Ext. : ' . $tempExt . '</small>';

            // Sonde intérieure + Watchdog
            if ($info['sensorMute']) {
                $sensorBadge = '<span class="label label-danger"><i class="fas fa-exclamation-triangle"></i> {{Muette}}</span>';
            } elseif ($info['sensorCollectDate'] !== null) {
                $sensorBadge = '<span class="label label-success">{{OK}}</span>';
            } else {
                $sensorBadge = '<span class="label label-default">{{Non configurée}}</span>';
            }
            $collectHtml = $sensorBadge;
            if ($info['sensorCollectDate'] !== null) {
                $collectHtml .= '<br><small>' . htmlspecialchars($info['sensorCollectDate'], ENT_QUOTES, 'UTF-8') . '</small>';
            }

            // Ouvertures
            if (!$info['hasOpenings']) {
                $openingHtml = '<span class="label label-default">{{Non configuré}}</span>';
            } elseif ($info['windowPause']) {
                $openingHtml = '<span class="label label-warning"><i class="fas fa-door-open"></i> {{Pause active}}</span>';
            } elseif ($info['openingState']) {
                $openingHtml = '<span class="label label-info"><i class="fas fa-door-open"></i> {{Ouverte (délai)}}</span>';
            } else {
                $openingHtml = '<span class="label label-success">{{Fermées}}</span>';
            }

            // Anti-court-cycle
            if ($info['shortCycleWait'] === 'start') {
                $shortCycleHtml = '<span class="label label-warning">{{Démarrage différé}}</span>';
            } elseif ($info['shortCycleWait'] === 'stop') {
                $shortCycleHtml = '<span class="label label-warning">{{Arrêt différé}}</span>';
            } else {
                $shortCycleHtml = '<span class="label label-success">{{OK}}</span>';
            }

            // Anticipation (coef + inertie + modèle)
            if ($info['secondesParDegre'] > 0) {
                $spdHtml = '<strong>' . round((float) $info['secondesParDegre'], 1) . ' s/°C</strong>';
                if ($info['tempsInertie'] > 0) {
                    $spdHtml .= '<br><small>{{Inertie}} : ' . round((float) $info['tempsInertie']) . ' s</small>';
                }
                $spdHtml .= '<br><span class="label label-info">' . htmlspecialchars((string) $info['learnModel'], ENT_QUOTES, 'UTF-8') . '</span>';
            } else {
                $spdHtml = '<span class="label label-default">{{Désactivée}}</span>';
            }

            // Apprentissage (cycles + dernière mesure)
            if ($info['autoLearn']) {
                $learnHtml = '<span class="label label-info">{{Auto}} (' . (int) $info['learnCount'] . ' {{cycles}})</span>';
                $last = $info['learnLastStatus'];
                if (is_array($last) && !empty($last['date'])) {
                    $badgeClass = !empty($last['accepted']) ? 'label-success' : 'label-warning';
                    $reasonTxt = isset($last['reason']) ? (string) $last['reason'] : '';
                    $learnHtml .= '<br><small>' . htmlspecialchars((string) $last['date'], ENT_QUOTES, 'UTF-8') . ' — ';
                    $learnHtml .= '<span class="label ' . $badgeClass . '">' . htmlspecialchars($reasonTxt, ENT_QUOTES, 'UTF-8') . '</span>';
                    if (!empty($last['spd_norm'])) {
                        $learnHtml .= ' (' . round((float) $last['spd_norm'], 1) . ' s/°C)';
                    }
                    $learnHtml .= '</small>';
                }
            } else {
                $learnHtml = '<span class="label label-default">{{Manuel}}</span>';
            }

            // Listeners
            $listenersBadge = ($info['isEnable'] && $info['listenersCount'] === 0)
                ? '<span class="label label-danger">0</span>'
                : '<span class="label label-info">' . (int) $info['listenersCount'] . '</span>';

            echo '<tr>';
            echo '<td><a href="' . htmlspecialchars($info['link'], ENT_QUOTES, 'UTF-8') . '">' . $info['name'] . '</a> ' . $enableBadge . '</td>';
            echo '<td>' . $statusBadge . ' ' . $modeBadge . '</td>';
            echo '<td>' . $tempsHtml . '</td>';
            echo '<td>' . $collectHtml . '</td>';
            echo '<td>' . $openingHtml . '</td>';
            echo '<td>' . $shortCycleHtml . '</td>';
            echo '<td><span class="label label-info">' . htmlspecialchars($formatDuration((int) $info['heatingTime']), ENT_QUOTES, 'UTF-8') . '</span></td>';
            echo '<td>' . $spdHtml . '</td>';
            echo '<td>' . $learnHtml . '</td>';
            echo '<td>' . $listenersBadge . '</td>';
            echo '</tr>';
        }
    }
    ?>
  </tbody>
</table>
