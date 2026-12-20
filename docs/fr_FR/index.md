# Plugin Chauffage

Ce plugin permet de piloter un équipement de chauffage en mode **ON/OFF** à partir d'une sonde de température intérieure, d'une consigne et d'un hystérésis configurable.

## Configuration de l'équipement

### Onglet Consignes
- **Consigne min / max (°C)** : bornes autorisées pour le réglage de la consigne.
- **Pas de consigne (°C)** : incrément des boutons `+` et `-` du widget (`0.5` par défaut).
- **Actions au passage en On / Off** : commandes exécutées lors de l'activation ou de la désactivation du chauffage (réordonnables par glisser-déposer).

### Onglet Chauffage
- **Température intérieure** : commande info numérique (ou formule combinant plusieurs sondes) utilisée pour la régulation.
- **Température extérieure** *(optionnel)* : commande info numérique écoutée en temps réel, utilisée pour l'affichage et l'anticipation.
- **Hystérésis min / max (°C)** :
  - la chauffe démarre lorsque `Température <= Consigne - Hystérésis min` ;
  - la chauffe s'arrête lorsque `Température >= Consigne + Hystérésis max`.
- **Nombre de répétitions** : nombre de renvois supplémentaires des commandes de démarrage/arrêt (1 fois par minute) afin de pallier une éventuelle perte de transmission.
- **Délai max sonde muette (min)** : coupe la chauffe par sécurité et génère une alerte dans le centre de messages Jeedom si la sonde intérieure ne répond plus au-delà de ce délai (`0` = désactivé).
- **Durée min de chauffe / d'arrêt (min)** : protection anti-court-cycle évitant les bascules trop rapprochées par hystérésis (`0` = désactivé). Les arrêts de sécurité (Off, sonde muette, ouverture, désactivation) restent toujours immédiats.
- **Température minimum (°C)**, **Secondes par degré**, **Temps mort d'inertie (s)**, **Anticipation maximale (min)**, **Montée min apprentissage (°C)** et **Apprentissage automatique** :
  - calculent l'anticipation avant le prochain passage en `On` du plugin **Agenda (Calendar)** selon la formule `temps_inertie + spd(T_ext) × ΔT`, plafonnée par `Anticipation maximale` (`180 min` par défaut) ;
  - l'apprentissage automatique invalide les cycles perturbés (ouverture, sonde muette, arrêt différé anti-court-cycle), utilise les températures intérieures et extérieures moyennes du cycle, sépare le temps mort d'inertie (`+0,2 °C`) de la vitesse de montée, rejette les valeurs aberrantes (`> ±50 %`), adapte progressivement son poids selon le nombre de cycles et l'amplitude de montée, bascule en régression linéaire 2 paramètres sur les 20 derniers cycles dès que 5 mesures couvrent ≥ 5 °C d'écart extérieur, et applique une rétroaction d'arrivée à l'heure cible du calendrier ;
  - un bouton **Réinitialiser l'apprentissage** permet de repartir à zéro (après travaux ou changement de matériel).
- **Actions démarrage / arrêt chauffage** : commandes exécutées lorsque le mode passe en `Chauffe` ou `Stoppé` (réordonnables par glisser-déposer).

### Onglet Ouvertures
- **Délai avant coupure (min)** : temps d'ouverture continue avant de suspendre la chauffe (`0` = immédiat).
- **Délai avant reprise (min)** : temps après fermeture de toutes les ouvertures avant de relancer la régulation (`0` = immédiat).
- **Capteurs d'ouverture** : liste des commandes binaires à surveiller, avec option d'inversion (`0 = ouvert`) par capteur.

## Commandes créées

- **Consigne** *(info/numérique — `THERMOSTAT_SETPOINT`)* et **Thermostat** *(action/slider — `THERMOSTAT_SET_SETPOINT`)*
- **Statut** *(info/autre : `On` / `Off` — `THERMOSTAT_MODE`)*, **Statut On** et **Statut Off** *(action/défaut — `THERMOSTAT_SET_MODE`)*
- **Température** *(info/numérique — `THERMOSTAT_TEMPERATURE`)* et **Température extérieure** *(info/numérique — `THERMOSTAT_TEMPERATURE_OUTSIDE`)*
- **Mode** *(info/autre : `Chauffe` / `Stoppé` — `THERMOSTAT_STATE_NAME`)*
- **Etat on suivant** *(info/autre)* : heure (et jour si différent d'aujourd'hui) de la prochaine chauffe
- **Secondes par degré** *(info/numérique, `s/°C`)* : vitesse de chauffe mesurée lors d'une montée >= 3 °C
- **Temps de chauffe du jour** *(info/numérique, `min`)* : durée cumulée de chauffe sur la journée en cours (affichable sur le widget)
- **Ouverture active** *(info/binaire — `OPENING`)* : passe à `1` lorsqu'au moins un capteur d'ouverture configuré est ouvert
- **Alerte sonde muette** *(info/binaire — `GENERIC_INFO`)* : passe à `1` lorsque la sonde intérieure dépasse le délai configuré sans relevé

## Page Santé

Un bouton **Santé** dans la barre de gestion du plugin ouvre une vue synthétique de toutes les zones : statut/mode, températures et consigne, date du dernier relevé sonde, état des ouvertures, anti-court-cycle, temps de chauffe journalier, coefficient d'anticipation et listeners actifs.
