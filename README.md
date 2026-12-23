# CWAI — Create With AI

Application web de pilotage de projets par équipes d'agents IA.

## Stack
- Interface : HTML, CSS, JavaScript
- Backend applicatif : PHP
- Persistance : SQLite
- Modèles IA : OpenRouter
- E-mails transactionnels : Brevo

## Configuration
Les paramètres sont centralisés dans les fichiers JSON du dossier `config/`.

- `config/secrets.json.example` : modèle de configuration des clés API et de l'expéditeur e-mail.
- `config/ai_models.json` : stratégie de sélection des modèles, rôles IA et limites locales.
- `config/departments.json` : départements et profils d'agents.

Compléter les valeurs nécessaires dans la configuration privée avant d'utiliser les fonctions correspondantes. Ne jamais publier de clé API ni de base de données.

## Fonctionnalités présentes
- Comptes, sessions et vérification d'adresse e-mail.
- Création et sauvegarde des projets.
- Conversation persistante avec la direction générale.
- Création d'un plan initial par l'IA.
- Création des équipes, missions, dépendances, livrables et décisions.
- Exécution contrôlée de la prochaine mission disponible.
- Historique des résultats et validation humaine des décisions.
- Sélection des modèles gratuits OpenRouter par rôle.

Les tâches sont lancées depuis l'interface : aucune exécution externe ou action irréversible n'est déclenchée sans validation.
