# Plugin Chauffage

Ce plugin permet de piloter un équipement de chauffage en mode **ON/OFF** à partir d'une sonde de température intérieure, d'une consigne et d'un hystérésis configurable.

## Configuration de l'équipement

### Onglet Consignes
- **Consigne min / max (°C)** : bornes autorisées pour le réglage de la consigne.
- **Actions au passage en On / Off** : commandes exécutées lors de l'activation ou de la désactivation du chauffage.

### Onglet Chauffage
- **Température intérieure** : commande info numérique (ou formule combinant plusieurs sondes) utilisée pour la régulation.
- **Température extérieure** *(optionnel)* : commande info numérique utilisée pour afficher la température extérieure et ajuster l'anticipation.
- **Hystérésis min / max (°C)** :
  - la chauffe démarre lorsque `Température <= Consigne - Hystérésis min` ;
  - la chauffe s'arrête lorsque `Température >= Consigne + Hystérésis max`.
- **Nombre de répétitions** : nombre de renvois supplémentaires des commandes de démarrage/arrêt (1 fois par minute) afin de pallier une éventuelle perte de transmission.
- **Température minimum (°C)** et **Secondes par degré** : paramètres utilisés pour calculer l'anticipation de la chauffe avant le prochain passage en `On` programmé dans le plugin **Agenda (Calendar)**.
- **Actions démarrage / arrêt chauffage** : commandes exécutées lorsque le mode passe en `Chauffe` ou `Stoppé`.

## Commandes créées

- **Consigne** *(info/numérique)* et **Thermostat** *(action/slider)*
- **Statut** *(info/autre : `On` / `Off`)*, **Statut On** et **Statut Off** *(action/défaut)*
- **Température** et **Température extérieure** *(info/numérique)*
- **Mode** *(info/autre : `Chauffe` / `Stoppé`)*
- **Etat on suivant** *(info/autre)* : heure prévue de la prochaine chauffe
- **Secondes par degré** *(info/numérique)* : vitesse de chauffe mesurée lors d'une montée >= 3 °C
