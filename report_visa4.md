# BUT3 R&T : SAE 5.01

## Développer et déployer un microservice dans un environnement virtualisé

<span style="font-size: 1.6em; color: gray;"><em>Compte rendu — VISA_4</em></span>

## Contexte

Le VISA_4 reprend le projet préparé lors du VISA_3. Cette version consiste à affiner la gestion de la session avec l'ajout d'un jeton JWT. 

Le jeton sera délivré par l'API d'authentification lors de la connexion de l'utilisateur. 

Avec ce jeton, on va pouvoir rendre les actions POST, PUT, DELETE dépendantes de ce jeton. 

## Partie IV : Authentification JWT

Pour la mise en place de l'autentification JWT, on va suivre les étapes suivantes : 

1. Création d'un "secret" partagé : on va générer un code long et aléatoire avec Openssl qu'on va ajouter comme variable d'environement. On va spécifier l'algorithme et la durée de vie d'un jeton. On va créer un fichier ``.env`` placé à coté de docker-compose.yaml et on y mettra les informations suivants : ``JWT_SECRET`` : la clé généré ; ``JWT_ALGORITHM`` : HS256 ; ``JWT_EXPIRE_MINUTES`` : la durée de validité du jeton. 

2. Ajout de la bibliotèque ``pyjwt`` et ``datetime`` aux fichiers requierment.txt des deux APIs. 

3. Modification de l'API d'authentification pour la délivrance du jeton en cas de réussite de connexion. Il va construire le jeton (identité, rôle, date d'émission et d'expiration) et signe le jeton avec le code secret. 

> **Test : un curl sur /login renvoie un jeton. On décode (le contenu est en base64) pour vérifier le rôle et la date d'expiration.**

4. Modification de l'API product pour qu'il vérifie le jeton. Un jeton absent, invalide ou expiré donne 401. Une seconde vérification du rôle qui renvoie 403 pour un non-admin. 

> **Test, depuis le conteneur web : sans en-tête → 401, jeton bidon → 401, jeton expiré → 401, jeton d'un simple utilisateur → 403, jeton d'un admin → succès.**

5. Enregistrement du jeton dans la session. On stock le jeton dans la variable ``$_SESSION`` à coté de l'email et du statut. On ajoute également ``session_regenerate_id(true)`` à ce moment

6. Gérer les refus coté PHP. 
    - 401 de api_products : vide la session et renvoie vers la connexion avec un message « session expirée »
    - 403 : message de droits insuffisants

>7. **Test de bout en bout**
>
>    - Admin : ajouter et supprimer un produit.
>    - Utilisateur simple : pas d'actions admin, et un appel direct avec son jeton renvoie 403.
>    - Attendre l'expiration : retour à la connexion.

Correctement différentier ces étapes va permettre de mieux se repérer où est-ce qu'on est dans le VISA_4. 

### IV.1. Création du secret partagé et du fichier d'environnement

On va utiliser l'outil en ligne https://www.cryptool.org/en/cto/openssl/ pour la génération de la clé. On va partir sur une clé de 512 bits soit soit 64 octects. On utilise la commande suivate : 

``openssl rand -hex 64``

On va désormais créer un fichier ``.env`` au même emplacement que le docker-compose.yaml. Le fichier docker-compose.yaml va le détecter automatiquement. 

Dans ce fichier on ajoute les lignes suivantes : 

```
JWT_SECRET=[coller le code secret]
JWT_ALGORITHM=HS256
JWT_EXPIRE_MINUTE=30
```

Normalement, on ajoute ce fichier au fichier .gitignore mais pour un facilité de deployement, on va conserver la prise en compte de ce fichier dans le commit et push. 

(Quand je fais mes tests, je modifie le code puis commit push. Je dois pull sur mon serveur après chaque commit.)

Dans le docker-compose.yaml, on ajoute la section suivante pour les deux services API : 

```yaml
environment:
    JWT_SECRET: ${JWT_SECRET}
    JWT_ALGORITHM: ${JWT_ALGORITHM}
```

### IV.2. Ajout des nouvelles dépendances et reconstruction des containers

Dans le fichier requierments.txt, on ajoute la dépendance ``pyjwt`` et ``datetime``. 

On redémarre les services et on les reconstruit avec la commande suivante : 

```bash
sudo docker compose up --build
```

### IV.3. Adaptation du code de l'API d'authentification

