# CWAI — Create With AI

Application web de pilotage de projets par équipes d'agents IA.

## Stack
- Interface : HTML, CSS, JavaScript
- Backend applicatif : PHP
- Persistance : SQLite
- Modèles IA : OpenRouter
- E-mails transactionnels : Brevo
- Intégration de dépôts : GitHub App

## Configuration
Les paramètres sont centralisés dans `config/secrets.json` (fichier privé, ignoré par Git).

- `config/secrets.json.example` : modèle de configuration des clés API et de l'intégration GitHub.
- `config/ai_models.json` : stratégie de sélection, modèles préférés, solutions de repli et limites locales OpenRouter.

### OpenRouter et erreurs 429

- CWAI ne sélectionne que les modèles gratuits (`:free`) et n'active aucun modèle payant automatiquement.
- Le catalogue des modèles est mis en cache pendant une requête PHP afin d'éviter les appels répétés inutiles.
- En cas de HTTP 429 ou 404 sur un modèle, CWAI tente au maximum un autre modèle gratuit, puis s'arrête pour éviter de marteler l'API.
- Les limites locales par défaut sont de 4 appels par minute et 30 appels par 24 heures. Elles sont configurables dans `config/ai_models.json` ; elles ne remplacent pas les limites imposées par OpenRouter ou les fournisseurs des modèles.
- La revue automatique d'un livrable utilise un seul appel IA. La réponse de l'agent auteur peut être demandée séparément depuis l'interface de revue.
- Si OpenRouter renvoie encore 429, attendre le délai indiqué ou réessayer plus tard. Un 429 lié au quota du compte ou au fournisseur ne peut pas être supprimé par le code.
- `config/departments.json` : départements et profils d'agents.

Ne jamais publier de clé API, clé privée GitHub, jeton d'installation ou base de données.

## Configurer la GitHub App

Créer une GitHub App dans les paramètres développeur de GitHub, puis configurer :

- **Homepage URL** : `https://cwai.ct.ws`
- **Setup URL** : `https://cwai.ct.ws/github_callback.php`
- **Webhook** : désactivé pour la première version.
- **Permissions de dépôt** :
  - Metadata : Read-only (obligatoire).
  - Contents : Read and write (lecture des fichiers et création de branches/correctifs après approbation).
  - Pull requests : Read and write (création des PR après approbation).
- **Permissions de compte** : aucune.
- **Events** : aucun événement requis au lancement.

Autoriser uniquement les dépôts nécessaires lors de l'installation de l'application. Copier l'App ID, le slug et la clé privée PEM téléchargée dans la section `github` de `config/secrets.json`. La clé privée doit être conservée côté serveur. Générer également une valeur aléatoire longue pour `encryption_key`, utilisée pour chiffrer les jetons d'installation dans SQLite. Le callback GitHub doit être `github_callback.php` sur le domaine public de CWAI.

Après connexion, l'utilisateur peut associer plusieurs dépôts à un projet. CWAI peut lire l'arborescence et les fichiers texte indiqués. Pour préparer une modification, l'utilisateur fournit les chemins concernés et la demande ; l'IA produit une proposition qui reste en attente. **Aucune écriture GitHub n'a lieu avant approbation explicite.** L'approbation crée une branche et une pull request ; elle ne fusionne jamais la PR.

## Fonctionnalités présentes

- Comptes, sessions et vérification d'adresse e-mail.
- Création et sauvegarde des projets.
- Conversation persistante avec la direction générale.
- Création d'un plan initial par l'IA.
- Création des équipes, missions, dépendances, livrables et décisions.
- Exécution contrôlée de la prochaine mission disponible.
- Historique des résultats et validation humaine des décisions.
- Sélection des modèles gratuits OpenRouter par rôle.
- Connexion GitHub App et association de plusieurs dépôts aux projets.
- Inspection d'arborescence et lecture de fichiers de dépôt.
- Préparation de propositions de correctifs et création de pull requests après approbation.
- Revue indépendante automatique après une mission et journal des échanges inter-agents ; réponse de l'agent auteur disponible via une revue manuelle.
- Onglet « Prise en main du système » dans le tableau de bord.

## Limites de cette version

- La communication inter-agents fonctionne actuellement sous forme de revue indépendante puis de réponse de l'agent auteur après chaque mission. Une discussion autonome et continue avec arbitrage et réaffectation dynamique reste à développer.
- La proposition de code est limitée aux fichiers explicitement fournis par l'utilisateur (8 maximum, 120 Ko cumulés en entrée) et à 500 Ko par fichier généré.
- La lecture de l'arborescence est limitée à 250 fichiers affichés.
- Les pull requests sont créées après approbation, mais leur fusion et le déploiement restent manuels.
- Les agents ne lancent pas encore automatiquement une boucle de missions en arrière-plan.
- Les résultats IA doivent être vérifiés. Une revue IA ne remplace pas des tests exécutés réellement.

