# Changelog Chauffage

## Corrections et améliorations
- Correction de bugs critiques PHP 8 (variable non définie dans `off()`, `return` au lieu de `continue` dans `cron()`, division par zéro et gestion des configurations vides).
- Correction du calcul de `getNextState()` (réinitialisation de `$position` par événement et filtrage des occurrences à plus de 120 s).
- Correction de la validation de la consigne côté serveur (`thermostat`) et côté widget (`-Infinity`, valeurs vides/`NaN`).
- Isolation JavaScript des widgets Dashboard et Mobile (compatibilité multi-équipements), correction du HTML et du chevauchement mobile.
- Refactorisation du backend (`chauffage.class.php`), activation du cache widget (`postToHtml`) et amélioration des logs.
- Modernisation de l'interface de configuration Jeedom 4.4 (suppression des `<form>` imbriqués, champs numériques, délégation JS asynchrone, protection des commandes système).
- Nettoyage des fichiers inutilisés issus du template de plugin.
