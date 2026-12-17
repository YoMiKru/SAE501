# BUT3 R&T : SAE 5.01

## Développer et déployer un microservice dans un environnement virtualisé

<span style="font-size: 1.6em; color: gray;"><em>Compte rendu — VISA_4</em></span>

## Contexte

Le VISA_4 reprend le projet préparé lors du VISA_3. Cette version consiste à affiner la gestion de la session avec l'ajout d'un jeton JWT. 

Le jeton sera délivré par l'API d'authentification lors de la connexion de l'utilisateur. 

Avec ce jeton, on va pouvoir rendre les actions POST, PUT, DELETE dépendantes de ce jeton. 

## Partie IV : Authentification JWT

Pour la mise en place de l'autentification JWT, on va suivre les étapes suivantes : 

1. Création d'un "secret" partagé : on va générer un code long et aléatoire avec Openssl qu'on va ajouter comme variable d'environement. On va spécifier l'algorithme et la durée de vie d'un jeton. On va créer un fichier ``.env`` placé à coté de docker-compose.yaml et on y mettra les informations suivants : ``JWT_SECRET`` : la clé généré ; ``JWT_ALGORITHM`` : HS256 ; ``JWT_EXPIRE_MINUTE`` : la durée de validité du jeton. 

2. Ajout de la bibliotèque ``pyjwt`` et ``datetime`` aux fichiers requierment.txt des deux APIs. 

3. Modification de l'API d'authentification pour la délivrance du jeton en cas de réussite de connexion. Il va construire le jeton (identité, rôle, date d'émission et d'expiration) et signe le jeton avec le code secret. 

> **Test : un curl sur /login renvoie un jeton. On décode (le contenu est en base64) pour vérifier le rôle et la date d'expiration.**

4. Enregistrement du jeton dans la session. On stock le jeton dans la variable ``$_SESSION`` à coté de l'email et du statut. On ajoute également ``session_regenerate_id(true)`` à ce moment

5. Modification de l'API product pour qu'il vérifie le jeton. Un jeton absent, invalide ou expiré donne 401. Une seconde vérification du rôle qui renvoie 403 pour un non-admin. 

> **Test, depuis le conteneur web : sans en-tête → 401, jeton bidon → 401, jeton expiré → 401, jeton d'un simple utilisateur → 403, jeton d'un admin → succès.**

6. Gérer les refus coté PHP. 
    - 401 de api_products : jeton non conforme (expiré ou non valide)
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

Dans le docker-compose.yaml, on ajoute la section suivante pour l'API d'authentification : 

```yaml
environment:
    JWT_SECRET: ${JWT_SECRET}
    JWT_ALGORITHM: ${JWT_ALGORITHM}
    JWT_EXPIRE_MINUTE: ${JWT_EXPIRE_MINUTE}
```

Et pour l'API products : 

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

Dans le fichier ``main.py`` de l'API d'authentification, on ajoute plusieurs éléments : 

```python
# Les variables globales obtenus depuis les variables d'environement
JWT_SECRET = os.getenv("JWT_SECRET")
JWT_ALGORITHM = os.getenv("JWT_ALGORITHM")
JWT_EXPIRE_MINUTE = os.getenv("JWT_EXPIRE_MINUTE")

# La fonction de génération de token. Il spécifie à l'interieur l'utilisateur et son role. Et retourne le jeton JWT entièrement signé avec la clé partagé. La date d'émission du token et d'expiration y figurent également.
def generate_token(user:str, role:str) -> str:
    print(f"LOG : Génération du token pour {user} avec le role {role}")

    now:datetime = datetime.now(timezone.utc)

    payload:dict = {"user":user, 
                         "role":role,
                         "iat":int(now.timestamp()),
                         "exp":int((now + timedelta(minutes=JWT_EXPIRE_MINUTE)).timestamp())
                         }
    
    print(f"LOG : Création du payload réussi : {payload}")
    
    encoded_payload:str = jwt.encode(payload=payload, key=JWT_SECRET, algorithm=JWT_ALGORITHM)
    print(f"LOG : Token encodé : {encoded_payload}")

    return(encoded_payload)


# Cette partie a été refait. Une erreur de type "Server Internal Error" remontait a chaque fois que le mot de passe ou le login était incorrect. 
@app.post("/login")
def login(user: User):
    bdd = None
    try:
        bdd = get_db_connection()
        with bdd.cursor() as cursor:
            cursor.execute(
                "SELECT Email, Statut FROM Utilisateur WHERE Email=%s AND Pass=%s",
                (user.username, user.password),
            )
            result = cursor.fetchone()

    except Exception as e:
        print(f"LOG : erreur base de données : {e}")
        raise fastapi.HTTPException(status_code=500, detail="Internal server error")
    finally:
        if bdd is not None:
            bdd.close()

    if result is None:
        raise fastapi.HTTPException(status_code=401, detail="Invalid username or password")

    print(f"LOG : connexion réussie pour {result['Email']}")

    return {
        "user": result["Email"],
        "admin": result["Statut"],
        # On ajoute dans le return l'argument token, on appel la fonction directement ici.
        "token": generate_token(user=result["Email"], role=result["Statut"]),
    }
```

### IV.4. Enregistrement dans la session PHP

L'obtention du jeton se fait. Désormais il faut que le jeton soit enregistré coté session PHP. 

Dans le fichier ``login_api.php``, on ajoute quelques éléments : 

```php
    if ($code === 200) {
        $data = json_decode($reponse, true);
        // Ajout du token pour la vérification
        if (!is_array($data) || !isset($data['user'], $data['admin'], $data['token'])) {
            throw new Exception('Réponse inattendue de l’API');
        }
        
        $_SESSION['email'] = $data['user'];
        $_SESSION['statut'] = $data['admin'];

        // Ajout du token
        session_regenerate_id(true);
        $_SESSION['token'] = $data['token'];

        $status = 'Succès';
        $redirect = '/index.php';
    } elseif ($code === 401) {
        $_SESSION['login_error'] = 'Email ou mot de passe incorrect.';
        $status = 'Échec';
        $role = 'N/A';
        $redirect = '/pages/login.php';
    } else {
        throw new Exception('Code HTTP inattendu : ' . $code);
    }
```

On a donc enregistré, dans la session le jeton encodé. Il va pour la suite être utilisé pour s'authentifier auprès de l'API products. 

On peut cependant tester le bon fonctionnement de cette partie : 

> **On obtient un token différent pour les différents utilisateurs et quand le mot de passe ou nom d'utilisateur est incorrect, on n'obtient pas de token.** <br>
> ![](images/visa_4/token_echec.png)<br>
> ![](images/visa_4/token_superuser.png)<br>
> ![](images/visa_4/token_simpleuser.png)

### IV.5. Modification de l'API products pour l'authentification avec jeton JWT

Le jeton d'authentification est enregistré dans la session de l'utilisateur, à coté de son email et statut : ``$_SESSION['token']``. 

On va modifier l'API product pour que les actions d'ajout et de suppression utilise le token comme authentification. Il va donc falloir adapter le code coté PHP pour le fournir. 

On va commencer par le code PHP. 

---

Dans le fichier ``add_action.php`` : 

1. On vérifie que l'argument 'token' est renseigné dans la session : 
```php
if (!isset($_SESSION['email']) || $_SESSION['statut'] !== 'admin' || !isset($_SESSION['token'])) {
    header("Location: /pages/login.php");
    exit();
}
```

2. On ajoute cette petite partie qui ajoute le token dans le **bearer** à la requête : 

```php
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $_SESSION['token']
]);
```

On fait la même chose pour le fichier ``delete_action.php``. 

--- 

Dans le fichier ``main.py`` de l'API product, on ajoute ces éléments : 

On importe les dépendances nécéssaires : 
```python
from fastapi.security import HTTPBearer, HTTPAuthorizationCredentials
import jwt
```

On crée une nouvelle variable globale ``security`` qui reprend le bearer HTTP. 
```python
security = HTTPBearer()
```

On ajoute le paramètre donnée par les requêtes : 
```python
credentials: HTTPAuthorizationCredentials = fastapi.Depends(security),
```

Et juste avant le return : 
```python
    token = credentials.credentials
    print("LOG : Token reçu = ", token)
```

On fait la même chose pour l'action DELETE. 

> **Test d'ajout de produit et observation des logs de API products** <br>
> ![](images/visa_4/token_recu_post.png) <br>
> On observe que on récupère bien le token envoyé

> **Test de suppression de produit et observation des logs de API products**<br>
> ![](images/visa_4/token_recu_delete.png)<br>
> On observe que on récupère bien le token envoyé

L'API reçoit bien, dans les deux cas, le token de l'utilisateur, la prochaine étape est d'utiliser ce token pour l'authentification de l'utilisateur avant d'effectuer l'action. 

---

Toujours dans le fichier ``main.py`` de l'API product. 

On ajoute les éléments suivant : 

Les variables globales pour le traitement du jeton
```python
JWT_SECRET = os.getenv("JWT_SECRET")
JWT_ALGORITHM = os.getenv("JWT_ALGORITHM")
```

Une nouvelle fonction de vérification de token : 
```python
def verify_token(token: str):
    try:
        payload = jwt.decode(
            token,
            JWT_SECRET,
            algorithms=[JWT_ALGORITHM]
        )

        print(f"LOG : [AUTH] Token JWT décodé : {payload}")
        print("LOG : [AUTH] Token JWT valide")
        return payload

    except jwt.ExpiredSignatureError:

        print("LOG : [AUTH] Token JWT expiré")
        raise fastapi.HTTPException(
            status_code=401,
            detail="Token expired"
        )

    except jwt.InvalidTokenError as e:

        print(f"LOG : [AUTH] Token JWT non valide : {e}")
        raise fastapi.HTTPException(
            status_code=401,
            detail="Invalid token"
        )
```

Et on utilise les informations du token en ajoutant le code suivant **au début** de la méthode (POST ou DELETE): 
```python
    payload = verify_token(token)

    # Exemple de récupération des informations
    email = payload.get("user")
    statut = payload.get("role")

    if statut != "admin":
        raise fastapi.HTTPException(
            status_code=403,
            detail="Administrator privileges required"
        )
```

>Lors des tests de fonctionnement, l'erreur suivante apparait : ``api_products  | LOG : [AUTH] Token JWT non valide : Issued At claim (iat) must be an integer.`` 
>
>Il est due au fait que dans la fonction de génération de token dans l'API d'authentification, on donnait la date d'émission et d'éxpiration sous le format "humain". Hors la dépendance jwt ne prend en charge que des dates de type Unix. On a donc corrigé ce problème dans l'API d'authentification : 
>
> ```python
>payload:dict = {"user":user, 
>   "role":role,
>   "iat":int(now.timestamp()),
>   "exp":int((now + timedelta(minutes=JWT_EXPIRE_MINUTE)).timestamp())
>   }
>```

### IV.6. Test de bon fonctionnement

> **Test d'ajout de produit avec validation du jeton ET avec avec les droits suffisant via l'inteface web**<br>
> ![](images/visa_4/token_valide_ajout.png)

> **Test de suppression de produit avec validation du jeton ET avec avec les droits suffisant via l'inteface web**<br>
> ![](images/visa_4/token_valide_suppression.png)

> **Test d'ajout de produit sans jeton via une requete curl depuis le container web**<br>
> ![](images/visa_4/sans_token_ajout_1.png)<br>
> ![](images/visa_4/sans_token_ajout_2.png)

> **Test de suppresion de produit sans jeton via une requete curl depuis le container web**<br>
> ![](images/visa_4/sans_token_suppression_1.png)<br>
> ![](images/visa_4/sans_token_suppression_2.png)

> **Test d'ajout de produit avec jeton expiré via l'interface web**<br>
> ![](images/visa_4/token_expire.png) <br>
> La variable d'environnement ``JWT_EXPIRE_MINUTE`` a été volontairement réduit de 30 à 1 minute. 

> **Test de suppresion de produit avec jeton mais sans droit admin via une requete curl depuis le container web**<br>
> ![](images/visa_4/token_valide_sans_droit_suppression_1.png)<br>
> ![](images/visa_4/token_valide_sans_droit_suppression_2.png)<br>
> J'ai récupéré un token depuis les logs après m'être connecté via l'interface web

### IV.7. Conclusion du VISA_4

Cette quatrième version permet de renforcer la sécurité de notre application avec la mise en place d'une authentification par jeton JWT. Le jeton est désormais généré par l'API d'authentification, enregistré dans la session PHP puis transmis à l'API products lors des opérations sensibles.

On a également ajouté une vérification du jeton et des droits de l'utilisateur directement dans l'API. Les différents tests réalisés permettent de vérifier le bon fonctionnement de cette protection : un jeton absent, invalide ou expiré entraîne un refus d'accès, tandis qu'un utilisateur sans les droits administrateur ne peut pas effectuer les actions réservées aux administrateurs.

Le VISA_4 permet donc d'avoir une authentification plus complète et une meilleure séparation des responsabilités entre les différents services de notre application.