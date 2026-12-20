# Plugin Chauffage pour Jeedom

Plugin de gestion de chauffage en mode **ON/OFF** pour **Jeedom 4.4+** avec gestion d'hystérésis, répétition des commandes et anticipation basée sur le plugin **Agenda (Calendar)** et la température extérieure.

## Fonctionnalités

- Régulation par consigne avec hystérésis minimale et maximale configurables.
- Actions personnalisées au passage en **On**, en **Off**, au démarrage et à l'arrêt de la chauffe.
- Répétition automatique des ordres de chauffe / arrêt (pour pallier les pertes de transmission radio).
- Anticipation de la chauffe avant la prochaine programmation du plugin **Calendar**, ajustée linéairement en fonction de la température extérieure.
- Mesure automatique du temps de montée en température (`Secondes par degré`).
- Widget dédié pour Dashboard et Mobile.

## Documentation

Voir [docs/fr_FR/index.md](docs/fr_FR/index.md) et [docs/fr_FR/changelog.md](docs/fr_FR/changelog.md).
