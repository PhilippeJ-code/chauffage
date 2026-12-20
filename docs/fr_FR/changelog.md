# Changelog Chauffage

## Évolutions fonctionnelles & finitions
- Ajout de la page **Santé** (`desktop/modal/health.php`) accessible depuis la gestion du plugin.
- Ajout des commandes binaires dédiées **Ouverture active** (`openingState`, `OPENING`) et **Alerte sonde muette** (`sensorAlert`, `GENERIC_INFO`).
- Affichage en temps réel sur le widget des états spéciaux (*Sonde muette*, *Ouverture*, *Anti-court-cycle*) et du **temps de chauffe du jour** (désactivable par équipement).
- Ajout de la sécurité **sonde muette** (coupure automatique + message d'alerte Jeedom).
- Ajout de la **détection d'ouvertures** (fenêtres/portes) avec délais configurables avant coupure et avant reprise.
- Ajout de la protection **anti-court-cycle** (durées minimales de chauffe et d'arrêt).
- Ajout de la commande **Temps de chauffe du jour** (`heatingTime`) et de l'**apprentissage automatique** des secondes par degré.
- Ajout des **Generic Types** Jeedom (`THERMOSTAT_*`) pour la compatibilité Jeedom Connect, HomeKit et assistants vocaux.
- Ajout du **pas de consigne** configurable, du **debounce** (400 ms) sur les boutons `+` / `-` du widget, et de l'affichage du jour dans `Etat on suivant` au-delà de 24 h.
- Unification des templates Dashboard et Mobile en un seul fichier.
- Ajout du réordonnancement par glisser-déposer (Sortable) sur les listes d'actions et rechargement automatique des options lors d'une saisie manuelle.
- Normalisation des paramètres dans `preSave()`, coupure de sécurité lors de la désactivation d'un équipement, rafraîchissement immédiat à la sauvegarde et écoute temps réel de la sonde extérieure.
- Alignement du fichier `LICENSE` sur GNU GPL v3.

## Corrections précédentes
- Correction de bugs critiques PHP 8 (`off()`, `cron()`, `getNextState()`, `execute()`, gestion des configurations vides).
- Isolation JS des widgets, correction HTML/CSS et nettoyage du template de plugin.
