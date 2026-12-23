# CWAI — Create With AI

Plateforme de création et de pilotage de projets par une organisation d'agents IA.

Stack : PHP 8.2+, SQLite (PDO), HTML, CSS, JavaScript, OpenRouter et Brevo.

## Installation
1. Héberger avec PHP 8.2+ et extensions PDO_SQLite, cURL, OpenSSL et mbstring.
2. Copier config/secrets.json.example vers config/secrets.json.
3. Renseigner les clés OpenRouter et Brevo, ainsi que l'adresse expéditeur vérifiée dans Brevo.
4. Donner les droits d'écriture à storage/.
5. Activer HTTPS et ouvrir index.php.

Ne jamais publier config/secrets.json, une clé API ou la base SQLite.
Les modèles payants sont désactivés par défaut. Le catalogue gratuit est récupéré dynamiquement auprès d'OpenRouter.
