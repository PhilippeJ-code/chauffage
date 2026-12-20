# Plugin Chauffage pour Jeedom

Plugin de gestion de chauffage en mode **ON/OFF** pour **Jeedom 4.4+** avec gestion d'hystérésis, protection anti-court-cycle, sécurité sonde muette, gestion des ouvertures et anticipation basée sur le plugin **Agenda (Calendar)** et la température extérieure.

## Fonctionnalités

- Régulation par consigne avec hystérésis minimale/maximale et pas de consigne configurables.
- Actions personnalisées et réordonnables (glisser-déposer) au passage en **On**, en **Off**, au démarrage et à l'arrêt de la chauffe.
- Répétition automatique des ordres de chauffe / arrêt (pour pallier les pertes de transmission radio).
- Sécurité **sonde muette** : coupure automatique et alerte Jeedom si la sonde intérieure ne remonte plus.
- **Protection anti-court-cycle** : durées minimales de chauffe et d'arrêt configurables.
- **Détection d'ouvertures** (fenêtres / portes) avec délais avant coupure et avant reprise.
- **Anticipation calendrier** ajustée linéairement selon la température extérieure, avec option d'**apprentissage automatique** des secondes par degré.
- Suivi du **temps de chauffe journalier** et prise en charge des **Generic Types** Jeedom (`THERMOSTAT_*`).
- Widget unifié pour Dashboard et Mobile avec debounce sur les réglages rapides de consigne.

## Documentation

Voir [docs/fr_FR/index.md](docs/fr_FR/index.md) et [docs/fr_FR/changelog.md](docs/fr_FR/changelog.md).
