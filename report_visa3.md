# BUT3 R&T : SAE 5.01

## Développer et déployer un microservice dans un environnement virtualisé

<span style="font-size: 1.6em; color: gray;"><em>Compte rendu — VISA_3</em></span>

## Contexte

Le VISA_3 reprend le projet préparé lors du VISA_2. Cette version consiste à ajouter une API Python qui permettra de réaliser les opérations CRUD sur au moins une table de données. 

Pour rappel, l'acronyme **CRUD** désigne **CREATE** (Créer), **READ** (Lire), **UPDATE** (Mettre à jour) et **DELETE** (Supprimer). 

Pour ce faire, on va utiliser la bibliothèque Python FastAPI qui, comme son nom l'indique, permet de créer rapidement une API. 

## Partie III : Mise en place d'une API CRUD en Python

Avant de directement adapter les opérations CRUD et de migrer tout le système, on va créer deux nouveaux services : api_auth et api_products. 

Le premier va nous servir à gérer l'authentification. Le second sera utilisé pour ajouter, lire, modifier et supprimer des données dans la table `Produit`. 

Cette séparation permet de conserver une architecture propre : chaque table possède sa propre API. Cela améliore également la sécurité, puisque les API sont indépendantes les unes des autres.

### III.1. Création des services API à vide

Avant de tout faire en même temps, on va avancer étape par étape. La première consiste à créer les deux nouveaux services. 

Pour ce faire, on développe l'architecture et on ajoute les dossiers et fichiers de configuration correspondants : 

```text
SAE501/
├── images/
├── raw/
├── VISA_1/
├── VISA_2/
│
└── VISA_3/
    └── codes/
        ├── api_auth/               <-- Nouveau dossier
        │   ├── app/
        │   │   └── main.py
        │   ├── Dockerfile
        │   └── requirements.txt
        │
        ├── api_products/           <-- Nouveau dossier
        │   ├── app/
        │   │   └── main.py
        │   ├── Dockerfile
        │   └── requirements.txt
        │
        ├── mariadb/
        │
        ├── web/
        │
        └── docker-compose.yaml
```

Création du **Dockerfile** : 

Les deux services sont des services « miroirs » : ils n'ont pas le même rôle, mais leur fonctionnement et leur configuration sont similaires. Ils ont donc la même configuration. 

- Image de départ basée sur **Python** : python:3.11.15-slim-trixie
- utilisation de dépendances : **fastapi** et **uvicorn**. Ils sont notés dans le fichier **requirements.txt**
- Installation des dépendances à partir du fichier requirements.txt
- Par mesure d'autonomie du conteneur, on **copie le répertoire app/**
- On expose l'utilisation du **port 8001**, utilisé pour communiquer avec l'API. 
- On lance **uvicorn** avec les paramètres correspondant qui va exécuter le programme situé dans le répertoire. 

On retrouve donc le Dockerfile suivant : 

```Dockerfile
FROM python:3.11.15-slim-trixie

WORKDIR /app

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY app/ .

EXPOSE 8001

CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8001"]
```

> **Preuve de fonctionnement :** capture du terminal après la construction et le démarrage des deux services, avec `docker compose ps` montrant `api_auth` et `api_products` à l'état `Up`.

![](images/visa_3/first_start_apis.png)


Maintenant que la configuration du Dockerfile a été faite, on va ajouter les deux services dans le fichier **docker-compose.yaml** qui se trouve à la racine de la version du projet. 

> Pour rappel : 
>
> Le fichier docker-compose.yaml permet de centraliser la configuration et l'orchestration de l'ensemble des conteneurs d'un projet Docker.
>
>Sans Docker Compose, il faudrait exécuter manuellement les différentes commandes docker build, docker run et configurer individuellement les réseaux, volumes, variables d'environnement et dépendances entre conteneurs.
>
>Avec Docker Compose, toute cette configuration est déclarée dans un seul fichier YAML. Il devient alors possible de démarrer ou d'arrêter l'ensemble des services avec une simple commande (``docker compose up -d`` ou ``docker compose down``).
>
>Cela facilite le déploiement, la maintenance et la reproductibilité de l'environnement, tout en garantissant une configuration cohérente entre les différents services.


On retrouve la configuration suivante : 


```yaml
services:
  [...]
  api_auth:
    build: ./api_auth
    container_name: api_auth
    restart: unless-stopped
    depends_on:
      - mariadb
    volumes:
      - ./api_auth/app:/app
    networks:
      - app_network

  api_products:
    build: ./api_products
    container_name: api_products
    restart: unless-stopped
    depends_on:
      - mariadb
    volumes:
      - ./api_products/app:/app
    networks:
      - app_network
```

Service ``api_auth`` : <br>
- build: ./api_auth : Construit l'image Docker à partir du Dockerfile situé dans le dossier api_auth.
- container_name: api_auth : Attribue le nom api_auth au conteneur.
- restart: unless-stopped : Assure le redémarrage automatique du conteneur en cas d'arrêt, sauf intervention manuelle.
- depends_on: - mariadb : Définit MariaDB comme dépendance, afin qu'il soit démarré avant l'API.
- volumes: ./api_auth/app:/app : Monte le dossier contenant le code source local dans le répertoire /app du conteneur.
- networks: - app_network : Connecte le service au réseau Docker app_network, permettant la communication avec les autres conteneurs du réseau.

Service ``api_products`` : <br>
Les paramètres sont identiques à ceux de `api_auth`, mais ils s'appliquent à l'API de gestion des produits, avec son propre Dockerfile et son propre répertoire de code source (`./api_products/app`).

### III.2. Test de fonctionnement avec retour simple

Pour vérifier que les services fonctionnent correctement, on va ajouter un petit programme dans le fichier main.py avec l'API pour qui renvoie un simple JSON contenant un "Hello World". 

```python
import fastapi

app = fastapi.FastAPI()

@app.get("/")
async def read_root():
    return {"Hello": "World"}
```

Le programme définit une route HTTP GET à la racine (/), associée à la fonction asynchrone read_root().
Lorsqu'un client accède à cette route, l'API lui retourne une réponse au format JSON contenant {"Hello": "World"}.

On va désormais vérifier le fonctionnement. On fait les tests depuis le conteneurs web : 

```bash
root@87263dc7b061:/var/www/html# curl http://api_auth:8001
{"Hello":"World"}
root@87263dc7b061:/var/www/html# curl http://api_products:8001
{"Hello":"World"}
```

> **Preuve de fonctionnement :** capture du terminal montrant les deux réponses `Hello World` obtenues depuis le conteneur `web`. Cette preuve valide la communication entre les conteneurs et les deux API.

![](images/visa_3/hello_world_api.png)

La résolution des noms est assurée par Docker : le nom de chaque conteneur permet aux autres services du réseau de le joindre. Les deux API renvoient bien une réponse. 

On peut également voir les requêtes dans les logs des services API : 
```bash
admin@debian-12-iut:~/SAE501/VISA_3/codes$ sudo docker compose logs api_auth
[sudo] Mot de passe de admin :
api_auth  | INFO:     Started server process [1]
api_auth  | INFO:     Waiting for application startup.
api_auth  | INFO:     Application startup complete.
api_auth  | INFO:     Uvicorn running on http://0.0.0.0:8001 (Press CTRL+C to quit)
api_auth  | INFO:     172.18.0.4:52756 - "GET / HTTP/1.1" 200 OK
```

```bash
admin@debian-12-iut:~/SAE501/VISA_3/codes$ sudo docker compose logs api_products
api_products  | INFO:     Started server process [1]
api_products  | INFO:     Waiting for application startup.
api_products  | INFO:     Application startup complete.
api_products  | INFO:     Uvicorn running on http://0.0.0.0:8001 (Press CTRL+C to quit)
api_products  | INFO:     172.18.0.4:56410 - "GET / HTTP/1.1" 200 OK
```

> **Preuve de fonctionnement :** capture des logs des deux API montrant leur démarrage et les requêtes `GET /` avec le code HTTP `200 OK`.

![](images/visa_3/logs_apis_hello_world.png)

On a donc la confirmation que la connexion API fonctionne. La prochaine étape est de programmer l'API pour qu'elle réponde au cahier des charges. 

### III.3. Configuration de l'API d'authentification

**J'ai comme habitude de commenter dans mes codes, la plupart du temps je mélange l'anglais et le français. Les commentaires en anglais sont aussi ajoutées à la main :)**

Pour qu'on puisse utiliser les variables d'environnement, on va déjà les ajouter ! <br>
On ajoute les lignes de la section "environment". Elles correspondent aux variables configurées plus haut dans le fichier pour le service MariaDB.  

```yaml
services:
  web:
    build: ./web
    ports:
      - "8080:80"

    volumes:
      - ./web/code/public:/var/www/html
      - ./web/code/src:/var/www/src
      - ./logs:/var/www/logs

    environment:
      DB_HOST: mariadb
      DB_PORT: "3306"
      DB_NAME: BDD_VISA2
      DB_USER: mariadb_user
      DB_PASSWORD: "05102006"

    depends_on:
      - mariadb

    networks:
      - app_network

  ###########################################
  mariadb:
    build: ./mariadb
    container_name: mariadb
    restart: unless-stopped

    environment:
      MARIADB_ROOT_PASSWORD: "05102006"
      MARIADB_DATABASE: "BDD_VISA2"
      MARIADB_USER: "mariadb_user"
      MARIADB_PASSWORD: "05102006"

    volumes:
      # Stockage réel de la base dans le projet
      - ./mariadb/data:/var/lib/mysql

      # Script d'initialisation
      - ./mariadb/23-ProduitsGourmands.sql:/docker-entrypoint-initdb.d/23-ProduitsGourmands.sql:ro

    networks:
      - app_network

    command: --general-log=1 --log-output=TABLE

  ############################################
  api_auth:
    build: ./api_auth
    container_name: api_auth
    restart: unless-stopped
    
    environment:
      DB_HOST: mariadb
      DB_PORT: "3306"
      DB_NAME: BDD_VISA2
      DB_USER: mariadb_user
      DB_PASSWORD: "05102006"

    depends_on:
      - mariadb
    volumes:
      - ./api_auth/app:/app
    networks:
      - app_network

  ############################################
  api_products:
    build: ./api_products
    container_name: api_products
    restart: unless-stopped

    environment:
      DB_HOST: mariadb
      DB_PORT: "3306"
      DB_NAME: BDD_VISA2
      DB_USER: mariadb_user
      DB_PASSWORD: "05102006"

    depends_on:
      - mariadb

    volumes:
      - ./api_products/app:/app
      - ./web/code/public/assets/images:/var/www/html/assets/images/        # Explication donnée plus tard pour cet ajout de volume
    networks:
      - app_network

  # Pour les deux APIs, on ne les exposes pas sur le port de l'hôte, 
  # elles sont accessibles uniquement via le réseau interne du docker-compose.

networks:
  app_network:
    driver: bridge
```

Une fois que c'est fait, on va pouvoir développer l'API d'authentification. Pour commencer, on va faire quelques expériences : 

```python
import fastapi

app = fastapi.FastAPI()

# Simple endpoint to test the API
@app.get("/helloworld")
async def read_root():
    return {"message": "Hello World"}

@app.get("/login")
async def login():
    return {"message": "Login endpoint"}
```

> **Preuve de fonctionnement :** capture des réponses obtenues avec les deux commandes cURL, montrant que chaque endpoint renvoie bien le JSON attendu.

![](images/visa_3/api_different_endpoint.png)

Avec cette nouvelle petite partie, on va tester 1 chose : vérifier les endpoints et le fonctionnement de l'API pour voir s'il répond bien ce qu'on lui demande. Si on exécute ces deux commandes, on observe bien qu'on a deux réponses différentes. Cette étape permet de "déclarer" à l'API que l'on peut avoir des requêtes GET avec tel ou tel point de terminaison. 

```bash
root@fc30c52265f6:/var/www/html# curl http://api_auth:8001/helloworld
{"message":"Hello World"}
```
```bash
root@fc30c52265f6:/var/www/html# curl http://api_auth:8001/login
{"message":"Login endpoint"}
```

On peut voir les logs des requêtes : 

```bash
admin@debian-12-iut:~/SAE501/VISA_3/codes$ sudo docker compose logs api_auth
api_auth  | INFO:     Started server process [1]
api_auth  | INFO:     Waiting for application startup.
api_auth  | INFO:     Application startup complete.
api_auth  | INFO:     Uvicorn running on http://0.0.0.0:8001 (Press CTRL+C to quit)
api_auth  | INFO:     172.18.0.5:39228 - "GET /helloworld HTTP/1.1" 200 OK
api_auth  | INFO:     172.18.0.5:49866 - "GET /login HTTP/1.1" 200 OK
```

Une fois qu'on a bien vérifié que la connectivité se fait, on peut créer une fonction qui va initier la connexion avec la base de données MariaDB. Pour ce faire on utilise la bibliothèque **PyMySQL**. 

J'ai déjà essayé d'utiliser la librairie **mariadb** mais l'installation échoue lors du déploiement du service due, à ce que j'ai compris, à des erreurs de compilation de code C (la librairie n'étant pas précompilée). La bibliothèque **PyMySQL** étant créé entièrement en Python fonctionne sans erreurs. On ajoute cette librairie dans le fichier requirements.txt. 

On retrouve donc la fonction suivante : 

```python
def get_db_connection():
    # on récupère les informations de connexion à la base de données depuis les variables d'environnement
    db_host = os.getenv("DB_HOST", "")
    db_port = int(os.getenv("DB_PORT", 3306))
    db_name = os.getenv("DB_NAME", "")
    db_user = os.getenv("DB_USER", "")
    db_password = os.getenv("DB_PASSWORD", "")

    # Create a connection to the MariaDB database
    return pymysql.connect(
        host=db_host,
        port=db_port,
        user=db_user,
        password=db_password,
        database=db_name,
        cursorclass=pymysql.cursors.DictCursor
    )
```

> **Preuve de fonctionnement :** capture d'un test réel de connexion à MariaDB ou des logs montrant que l'API démarre et parvient à interroger la base. Ne montre pas les mots de passe.

![](images/visa_3/logs_communication_mariadb_api_auth.png)

Et comme on peut le voir dans la capture suivante la correspondance IP : 
![](images/visa_3/correspondance_ip.png)

Pour la récupération de variable d'environnement, on utilise la librairie **os**. La librairie faisant déjà partie intégrante de la bibliothèque Python 3.xx, on a pas besoin de l'ajouter dans le fichier requirements.txt. 

On peut désormais créer la dernière partie de cette API : la **méthode POST**. Pour rappel, jusqu'à maintenant on a utilisé la **méthode GET** qui permet de récupérer des informations depuis un serveur, sans modifier ses données. Alors que la méthode POST permet d'envoyer des informations à un serveur, généralement pour créer ou traiter une ressource. Dans notre cas, ce sont les identifiants et mots de passe des utilisateurs. 

Pour commencer, on déclare notre endpoint avec le décorateur @app.post("/login"). On définit également un paramètre user de type User, qui correspond au modèle Pydantic créé précédemment. Celui-ci permet de vérifier et de structurer les données reçues dans la requête.

```python
@app.post("/login")
async def login(user: User):
```

On initialise ensuite un dictionnaire response, qui permet de définir une réponse par défaut en cas d'erreur. On récupère également une connexion à la base de données grâce à la fonction get_db_connection() créée précédemment.

```python
response: dict = {
    "status": "Error",
    "message": "Go see the logs for more information",
}

bdd = get_db_connection()
```

Une fois la connexion établie, on ouvre un curseur afin d'exécuter une requête SQL. Celle-ci recherche dans la table Utilisateur un enregistrement correspondant à l'adresse e-mail et au mot de passe transmis par l'utilisateur. La méthode fetchone() permet ensuite de récupérer le résultat de cette recherche.

```python
try:
    with bdd.cursor() as cursor:
        sql = "SELECT Email, Pass, Statut FROM Utilisateur WHERE Email=%s AND Pass=%s"
        cursor.execute(sql, (user.username, user.password))
        result: dict = cursor.fetchone()
finally:
    bdd.close()
```

On utilise ici des paramètres %s pour transmettre les identifiants à la requête SQL. Cela permet notamment d'éviter de construire directement la requête avec les données reçues de l'utilisateur. Le bloc finally garantit également que la connexion à la base de données sera fermée, même si une erreur survient pendant l'exécution de la requête.

Une fois la recherche effectuée, on vérifie si un résultat a été trouvé. Si c'est le cas, on considère que l'authentification a réussi et on prépare une réponse contenant le statut de connexion, l'adresse e-mail de l'utilisateur ainsi que son statut administrateur.

```python
if result:
    response = {
        "status": "Success",
        "user": result["Email"],
        "admin": result["Statut"] == "admin"
    }
```

Dans le cas contraire, aucun utilisateur correspondant aux identifiants transmis n'a été trouvé. On renvoie alors une erreur HTTP 401, qui indique que l'authentification a échoué.

```python
else:
    raise fastapi.HTTPException(
        status_code=401,
        detail="Invalid username or password"
    )
```

Enfin, si l'authentification a réussi, on retourne le dictionnaire response au client. FastAPI se charge automatiquement de convertir ce dictionnaire en réponse JSON.

```python
return response
```

> **Preuve de fonctionnement :** captures d'un test de connexion réussi et d'un test avec un mot de passe incorrect. On doit voir une connexion acceptée dans le premier cas et une réponse négative dans le second.

![](images/visa_3/api_connexion_mdp_faux.png)

On a donc la partie, complète, suivante : 

```python
@app.post("/login")
async def login(user: User):
    # Check if the user is in the database and if the password is correct and send back the status of the user
    response:dict = {    
        "status": "Error", 
        "message": "Go see the logs for more information",
    }
    
    bdd = get_db_connection()
    try:
        with bdd.cursor() as cursor:
            sql = "SELECT Email, Pass, Statut FROM Utilisateur WHERE Email=%s AND Pass=%s"
            cursor.execute(sql, (user.username, user.password))
            result:dict = cursor.fetchone()
    
    finally:
        bdd.close()
    
    if result:
        response = {
            "status": "Success",
            "user": result["Email"],
            "admin": result["Statut"] == "admin"
        }
    else:
        raise fastapi.HTTPException(
            status_code=401,
            detail="Invalid username or password"
        )
    
    return response
```

Ce qu'il nous reste à dire pour la partie authentification est d'adapter le code PHP du service web. 

### III.4. Adaptation du code d'authentification PHP

Actuellement, le code d'authentification PHP a son propre système d'authentification de la base de données de donnée MariaDB et surtout demande de lui même les informations. 

Pour une meilleure compréhension, on va partir d'un fichier PHP vierge : login_api.php où on reprend uniquement certains éléments de login_action.php : 

```php
<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_POST['email'], $_POST['password'])) {
    header('Location: /pages/login.php');
    exit();
}

$email = trim($_POST['email']);
$password = $_POST['password'];

header('Location: ' . $redirect);
exit();
?>
```

Ce code permet de préparer le traitement d'une connexion utilisateur. Il vérifie que les informations nécessaires ont bien été envoyées depuis le formulaire de connexion, récupère et nettoie l'adresse e-mail, puis prépare la redirection de l'utilisateur vers une autre page. La gestion de la session permet de conserver les informations de connexion entre les différentes pages du site.

Pour la requête vers l'API, on va utiliser **cURL** (Client URL) qui permet d'émettre différentes requêtes à des URLs en tant que client. Dans notre cas, on va émettre une requête avec la méthode **POST**. Pour ce faire, on a cette syntaxe : 

```php
    $donnees = array(
        'nom_donnee' => 'valeur',
        ...
    );

    $ch = curl_init();

    curl_setopt_array($ch, array(
        CURLOPT_URL => 'http://lien_cible.fr/endpoint',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(xxxx);
        CURLOPT_HTTPHEADER => array('Content-Type: application/xxxx');
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5
    ));

    $reponse = curl_exec($ch);

    curl_close($ch);
```

La variable ``$donnees`` est un tableau correspondant aux données qu'on souhaite envoyer vers l'API. Dans notre cas, on va vouloir envoyer l'adresse e-mail de l'utilisateur et son mot de passe. 

La fonction ``curl_init()`` permet d'initialiser une nouvelle session cURL et de retourner un descripteur (handle) cURL destiné à être utilisé avec d'autres fonctions comme ``curl_setopt()``, ``curl_exec()`` ou encore ``curl_close()``. 

La fonction ``curl_setopt_array()`` est une variante de ``curl_setopt()`` qui permet de spécifier différents paramètres sous la forme d'un tableau. On y renseigne notamment 3 paramètres pertinents : 

- CURLOPT_URL : On spécifie l'URL qu'on souhaite joindre les informations, dans notre cas : **http://api_auth:8001/login**

- CURLOPT_POST : Permet de spécifier si on veut utiliser la méthode **POST**. 

- CURLOPT_POSTFIELDS" : Spécifie les données qu'on envoie dans la requête grâce à la méthode **POST**, on n'oublie pas d'encoder les données.

- CURLOPT_HTTPHEADER" : Spécifie le type de donnée qu'on envoie. Dans notre cas, on envoie un **JSON**. 

On retrouve donc le bloc correspondant : 

```php
curl_setopt_array($ch, array(
    CURLOPT_URL => 'http://api_auth:8001/login',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($donnees),
    CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 5
));
```

La fonction ``curl_exec()`` permet d'exécuter la requête cURL. On peut extraire la réponse.
La fonction ``curl_close()``  permet de fermer le client URL. 

On a donc préparé, exécuté et récupéré la réponse de la requête. Maintenant on peut la traiter. Pour ce faire, on retrouve le code suivant : 

```php
if ($reponse === false) {
        throw new Exception('Erreur cURL : ' . curl_error($ch));
    }

    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($code === 200) {
        $data = json_decode($reponse, true);
        if (!is_array($data) || !isset($data['user'], $data['admin'])) {
            throw new Exception('Réponse inattendue de l’API');
        }
        
        $_SESSION['email'] = $data['user'];
        $_SESSION['statut'] = $data['admin'];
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

Ce bloc permet de traiter la réponse renvoyée par l'API d'authentification. Il vérifie d'abord si une erreur cURL est survenue, puis récupère le code HTTP de la réponse.

Si l'authentification réussit (code 200), les données JSON sont récupérées et les informations de l'utilisateur sont enregistrées dans la session PHP. L'utilisateur est ensuite redirigé vers la page d'accueil.

Si les identifiants sont incorrects (code 401), un message d'erreur est enregistré dans la session et l'utilisateur est redirigé vers la page de connexion.

Enfin, si une autre erreur survient ou si la réponse de l'API est inattendue, une exception est déclenchée.

On retrouve donc le code suivant : 

```php
<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_POST['email'], $_POST['password'])) {
    header('Location: /pages/login.php');
    exit();
}

$email = trim($_POST['email']);
$password = $_POST['password'];

try {
    $donnees = array(
        'username' => $email,
        'password' => $password
    );

    $ch = curl_init();
    curl_setopt_array($ch, array(
        CURLOPT_URL => 'http://api_auth:8001/login',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($donnees),
        CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5
    ));

    $reponse = curl_exec($ch);

    // curl_exec ne lève pas d'exception : il renvoie false si l'API est injoignable
    if ($reponse === false) {
        throw new Exception('Erreur cURL : ' . curl_error($ch));
    }

    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($code === 200) {
        $data = json_decode($reponse, true);
        if (!is_array($data) || !isset($data['user'], $data['admin'])) {
            throw new Exception('Réponse inattendue de l’API');
        }
        
        $_SESSION['email'] = $data['user'];
        $_SESSION['statut'] = $data['admin'];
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
}
catch (Exception $e) {
    error_log('Erreur de connexion à l’API : ' . $e->getMessage());
    $_SESSION['login_error'] = 'Service temporairement indisponible. Réessayez plus tard.';
    $status = 'Erreur API';
    $role = 'N/A';
    $redirect = '/pages/login.php';
}
finally{
    curl_close($ch);
}

header('Location: ' . $redirect);
exit();

?>
```

Puisque le nom du fichier est différent du précédent, il ne faut pas oublier de changer la valeur de l'action dans la page login.php : 

```html
<form method="POST" action="/pages/login_api.php" onsubmit="return verifForm();">
```

> **Preuve de fonctionnement :** capture de l'interface web après une connexion réussie, puis après une tentative avec des identifiants incorrects. Montre également que le menu affiché correspond au statut du compte connecté.

![](images/visa_3/connexion_simplleuser.png)
![](images/visa_3/connexion_simpleuser_reussi.png)

![](images/visa_3/connexion_superuser.png)
![](images/visa_3/connexion_superuser_reussi.png)


### III.5. Configuration de l'API des produits

Le but de cette API est de gérer toutes les opérations CRUD sur la table Produit de notre base de données MariaDB.

C'est un service indépendant qui permet de :

- Ajouter de nouveaux produits au catalogue
- Récupérer une liste
- Modifier les informations d'un produit
- Supprimer un produit si nécessaire

Cette séparation est importante pour garder une architecture propre : chaque table a sa propre API dédiée, ce qui permet aussi une meilleure sécurité puisque les APIs sont indépendantes.

**Architecture des routes (endpoints)**
Comme dans le code PHP, on va structurer l'API avec des routes bien définies :

- GET	    /products : Liste tous les produits du catalogue
- POST	    /products : Créer un nouveau produit (CRUD - Create)
- PATCH	    /products/{id} : Modifier un produit (CRUD - Update)
- DELETE	/products/{id} : Supprimer un produit (CRUD - Delete)


**Modèle de données Pydantic**
Comme pour l'API d'authentification, on va utiliser la librairie Pydantic pour valider et structurer les données reçues :

```python
class Product(pydantic.BaseModel):
    name: str                    # Nom du produit 
    price: float                 # Prix en euros
    bio: bool                    # Est-ce que c'est bio ?
    producteur:str               # Le nom du producteur
    image_path:str               # Le chemin de l'image ajouté (OPT)
```

Au niveau du code, on retrouve les mêmes librairies que pour l'API d'authentification, à savoir : fastapi, pydantic et pymysql. On retrouve également la fonction get_db_connection() pour se connecter à la base de données adaptés pour la table Produit.

On a cependant, une classe Product qui permet de définir le modèle de données pour les produits. Cette classe hérite de pydantic.BaseModel et définit les champs attendus pour un produit : name, price, bio, producteur et image_path.

On a toujours un endpoint Hello World pour vérifier que l'API répond lors de la requête GET. On a également un endpoint GET /products qui permet de récupérer tous les produits de la base de données. 

```python
@app.get("/products")
async def read_root(ville: str = "*"):
    # Renvoie tous les produits si la ville est "*", sinon renvoie les produits de la ville spécifiée
    # Renvoie sous d'un dictioonnaire avec un status et les produits ou un message d'erreur
    # La liste des produits est sous forme d'une liste de dictionnaires qui est dans le dictionnaire de réponse sous la clé "products"
    try:
        bdd = get_db_connection()
        with bdd.cursor() as cursor:
            sql = """
                SELECT *
                FROM Produit
                INNER JOIN Producteur
                ON Produit.NoProducteur = Producteur.NoProducteur
            """

            if ville != "*":
                sql += " WHERE Producteur.Ville = %s"
                cursor.execute(sql, (ville,))
            else:
                cursor.execute(sql)

            result: list[dict] = cursor.fetchall()

            # print(f"LOG : {result}")

        if not result:
            response = {"status": "Error", "message": "Erreur lors de la récupération des produits"}
        else:
            response = {"status": "Success", "products": result}
    except Exception as e:
        response = {"status": "Error", "message": str(e)}
    finally:
        bdd.close()

    return response
```

Ce code renvoie un dictionnaire JSON contenant le statut de la requête et la liste des produits récupérés depuis la base de données. Si une ville spécifique est fournie, seuls les produits de cette ville seront renvoyés. Sinon, tous les produits seront listés.

---

Le code PHP de la page index.php doit également être modifié afin de s'adapter à notre nouvelle architecture. Jusqu'à maintenant, la page récupérait directement les produits depuis la base de données MariaDB grâce à une connexion PDO.

Désormais, cette récupération passe par notre API api_products. Cela permet de centraliser les interactions avec la base de données dans notre API, plutôt que de laisser plusieurs parties de notre application communiquer directement avec MariaDB.

On en profite également pour améliorer le système de filtrage des produits. Jusqu'à maintenant, les villes disponibles dans le formulaire étaient définies manuellement. Il fallait donc modifier le code HTML à chaque ajout d'une nouvelle ville.

On va remplacer ce fonctionnement par une génération dynamique des choix, directement à partir des produits récupérés depuis l'API.

On passe de ce formulaire statique :
```html
<form id="filtre-form">
    <label for="ville">Filtrer par ville :</label>
    <select name="ville" id="ville">
        <option value="">-- Toutes --</option>
        <option value="Lannion">Lannion</option>
        <option value="Brest">Brest</option>
        <option value="Rennes">Rennes</option>
    </select>
</form>
```

à ce nouveau formulaire dynamique :
```php
<form id="filtre-form" method="GET">
    <label for="ville">Filtrer par ville :</label>
    <select name="ville" id="ville" onchange="this.form.submit()">
        <option value="*">-- Toutes --</option>

        <?php foreach ($villes as $ville): ?>
            <option value="<?= htmlspecialchars($ville) ?>"
                <?= $villeSelectionnee === $ville ? 'selected' : '' ?>>
                <?= htmlspecialchars($ville) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label for="bio">Filtrer par agriculture biologique :</label>
    <select name="bio" id="bio" onchange="this.form.submit()">
        <option value="*" <?= $bioSelectionne === '*' ? 'selected' : '' ?>>Tous</option>
        <option value="1" <?= $bioSelectionne === '1' ? 'selected' : '' ?>>Bio</option>
        <option value="0" <?= $bioSelectionne === '0' ? 'selected' : '' ?>>Non bio</option>
    </select>
</form>
```

On ajoute également un deuxième filtre permettant de choisir entre les produits biologiques et non biologiques. C'est un petit bonus qui permet d'affiner davantage l'affichage.

**Récupération des produits depuis l'API**

Dans index.php, on supprime donc l'ancienne connexion PDO et la requête SQL qui permettait de récupérer directement les produits depuis MariaDB.

On utilise désormais cURL pour contacter notre API api_products, qui se charge elle-même de communiquer avec la base de données.

```php
$ch = curl_init("http://api_products:8001/products");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
```

La réponse reçue est ensuite convertie depuis le format JSON vers un tableau associatif PHP avec ``json_decode()``. On peut ainsi récupérer la liste des produits et exploiter leurs différentes informations directement dans notre page.

On ajoute également quelques vérifications afin de s'assurer que la requête a bien fonctionné et que l'API a renvoyé les données attendues.

**Génération des villes et application des filtres**

Une fois les produits récupérés, on utilise array_column() pour extraire toutes les villes présentes dans la liste. ``array_unique()`` permet ensuite de supprimer les doublons, tandis que sort() trie les villes par ordre alphabétique.

Les choix disponibles dans le formulaire sont donc automatiquement adaptés aux données renvoyées par l'API.

Enfin, on utilise ``array_filter()`` pour appliquer les critères de sélection aux produits déjà récupérés. Si une ville particulière est sélectionnée, seuls les produits associés à cette ville sont conservés. Le même principe est appliqué au filtre BIO.

Important : les filtres sont appliqués en PHP, après récupération de la liste des produits. En revanche, comme le formulaire utilise la méthode `GET` et recharge la page à chaque changement, le script PHP est réexécuté et effectue à nouveau l'appel à l'API. Il ne s'agit pas d'une requête SQL filtrée par ville ou par statut BIO : le filtrage est effectué côté PHP.

Cette modification permet donc de rendre la page d'accueil plus dynamique, tout en séparant mieux les responsabilités entre notre interface PHP, notre API FastAPI et notre base de données MariaDB.

> **Preuve de fonctionnement :** capture de la page d'accueil affichant les produits récupérés depuis l'API. 

![](images/visa_3/produit_filtre_all.png)
![](images/visa_3/produit_filtre_bio_grenoble.png)
![](images/visa_3/produit_filtre_non_bio_lannionpng.png)



---

**Fonctions d'insertion, de modification et de suppression de produits**

La page de modification de produit n'a jamais été réellement implémentée. La page existe, on peut choisir un produit mais aucune option de modification de ce produit n'a jamais été fait. 

C'est pour cette raison et le manque de temps que la page modification ne va pas être migrée vers l'API.

On ne fera donc que la partie **insertion** et **suppression**. 

---

**Fonction suppression**

Pour cette fonction, on utilisera l'opération **DELETE** en prenant depuis l'endpoint l'information qui permettra d'identifier quel produit supprimer : **l'identifiant du produit**. 

```python
@app.delete("/products/{id}")
async def delete_product(id: int):
    try:
        bdd = get_db_connection()
        with bdd.cursor() as cursor:
            sql = "DELETE FROM Produit WHERE NoProduit = %s"
            cursor.execute(sql, (id,))

        response = {"status":"Success","message":f"le produit {id} a été supprimé"}

    except Exception as e:
        response = {"status":"Error","message":"Suppression impossible"}
    finally:
        bdd.close()
        
    return response
```

Pour tester l'API, on peut utiliser, depuis le conteneur `web`, une requête DELETE via cURL en indiquant directement son identifiant dans l'URL :

```bash
curl -X DELETE http://api_products:8001/products/12
```

> **Preuve de fonctionnement :** capture du terminal montrant la commande `curl -X DELETE` et la réponse JSON de réussite. 

![](images/visa_3/popcorn_present.png)

![](images/visa_3/pop_up_delete.png)

![](images/visa_3/popcorn_non_present.png)


On obtient la réponse de l'API : 

```json
{"status":"Success","message":"Le produit 12 a été supprimé"}
```

> **Preuve de fonctionnement :** capture de la liste des produits ou de la base de données après la suppression, montrant que le produit ciblé n'est plus présent.

Le popcorn a réellement été supprimé. 

![](images/visa_3/bdd_popcorn.png)

Pour que la page delete_product.php puisse utiliser l'API, elle doit être entièrement revue. Pour commencer, on supprime toute la partie de connexion à la base de données qui permettait de récupérer la liste des produits. On remplace ça par l'utilisation de l'API, comme dans ``index.php``. 

Dans le fichier ``delete_product.php,`` on retrouve le formulaire utilisant la méthode ``POST`` et avec l'action delete_action.php. On va garder cette configuration mais on va légèrement modifier le "name" de l'option du formulaire et passer de ``name="nom"`` à ``name="id"``. On récupère l'ID du produit. 

Et dans le fichier ``delete_action.php``, repris de zéro, on récupère la valeur de l'identifiant envoyé avec la méthode POST. On supprime ensuite le produit via cURL et la méthode DELETE. On ajoute également une fenêtre pop-up indiquant si l'opération a été une réussite ou non. 

```php
<?php
session_start();

if (!isset($_SESSION['email']) || $_SESSION['statut'] !== 'admin') {
    header("Location: /pages/login.php");
    exit();
}

$id = $_POST['id'];

error_log("LOG : " . $id);

$ch = curl_init("http://api_products:8001/products/" . $id);

curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
curl_close($ch);

// Décodage de la réponse JSON
$data = json_decode($response, true);

// Vérification du statut
if (isset($data['status']) && $data['status'] === "Success") {
    echo "<script>
        alert('Produit supprimé avec succès !');
        window.history.back();
    </script>";
} else {
    echo "<script>
        alert('Erreur lors de la suppression du produit.');
        window.history.back();
    </script>";
}

?>
```

---

**Fonction d'insertion**

Le portage de la fonction d'insertion dans l'API `api_products` a été réalisé avec l'aide de Claude. Il y avait beaucoup de détails : l'option d'ajout d'un producteur, les arguments classiques et l'image du produit qu'il fallait gérer. 

Le fonctionnement reprend celui du fichier `add_action.php` développé précédemment. Celui-ci gérait également l'écriture de l'image dans le répertoire correspondant. Désormais, cette opération est prise en charge par l'API. 

Dans le fichier ``docker-compose.yaml``, on ajoute la ligne suivante pour le service `api_products` : 

```yaml
- ./web/code/public/assets/images:/var/www/html/assets/images/
```

Puisque le service web ne fait que lire le dossier contenant les images et que l'écriture des images se fait désormais via le service `api_products`, on peut affiner les droits d'accès aux dossiers. 

Pour l'ajout d'un produit, l'API attend une requête utilisant la méthode POST avec différents arguments. Les données envoyées dépendent du choix effectué dans le formulaire : sélection d'un producteur déjà enregistré ou ajout d'un nouveau producteur. L'image du produit est également envoyée si elle a été renseignée. 

On peut tester l'ajout d'un produit depuis le bash du service web :

```bash
curl -X POST http://api_products:8001/products \
  -F "product_name=Pommes" \
  -F "price=2.50" \
  -F "bio=1" \
  -F "producteur=1"
```

Cette requête permet d'ajouter un produit avec comme producteur dont l'identifiant est 1 et sans image : 

```json
{"status":"Success","message":"Produit ajouté avec succès","product_id":12,"image_path":null}
```

> **Preuve de fonctionnement :** capture du terminal montrant la commande cURL et la réponse JSON de réussite. Ajoute ensuite une capture de la page d'accueil où le nouveau produit apparaît.

![](images/visa_3/curl_add.png)

Désormais, on peut mettre à jour la page add_product pour qu'elle utilise l'API. Pour ce faire, on doit modifier la manière dont la page obtient la liste des producteurs, avant, c'est PHP qui regardait dans la BDD, maintenant, on doit passer par l'API. 

On demande la liste des produits auprès de l'API `api_products`s grâce à l'endpoint : ``http://api_products:8001/products``. On obtient une réponse dictionnaire en JSON avec le statut et la seconde clé qui a pour valeur une liste de dictionnaire de tous les produits également leur producteur. 

*Disclaimer : Oui, ce n'est pas opti, on peut, en soit, créer un nouveau service API pour récupérer uniquement la liste des producteurs directement. Cependant, le sujet ne nous demande pas d'être très opti :)*

Pour récupérer uniquement ce qui nous intéresse, les noms et prénoms des producteurs **SANS** doublon, on crée une liste des producteurs déjà connus en lisant petit à petit la liste.

> **Preuve de fonctionnement :** capture du formulaire d'ajout montrant la liste des producteurs. Vérifie que chaque producteur n'apparaît qu'une seule fois, même s'il possède plusieurs produits. 

![](images/visa_3/liste_producteur_sans_doublon.png)

```php
            <?php
            $dejaAffiches = [];

            foreach ($producteurs as $row) {
                if (!in_array($row['NoProducteur'], $dejaAffiches)) {
                    $dejaAffiches[] = $row['NoProducteur'];

                    echo '<option value="' . htmlspecialchars($row['NoProducteur']) . '">'
                        . htmlspecialchars($row['Nom'] . ' ' . $row['Prenom'])
                        . '</option>';
                }
            }
            ?>
```

On n'oublie pas d'ajouter, en début de fichier, l'initialisation des requêtes de données via l'API. 

Pour le portage de PHP vers API, le fichier qui nous intéresse le plus est le fichier ``add_action.php``. C'est dedans qu'on récupère les valeurs des champs via la méthode POST. Et on initialise les variables en fonction des options choisi (si nouveau producteur est choisi alors on initialise les variables correspondantes). On envoie ensuite une requête POST à l'API avec les informations nécessaires. 

```php
$nom = $_POST['nom'];
$prix = $_POST['prix'];
$bio = $_POST['bio'];
$producteur = $_POST['producteur'];

if ($producteur == "nouveau"){
    $producteur_nom = $_POST['producteur_nom'];
    $producteur_prenom = $_POST['producteur_prenom'];
    $producteur_ville = $_POST['producteur_ville'];
    }

if (isset($image)){
    $image = $_FILES['image'];
}

error_log("Initialisation de l'ajout de produit : " . $nom);

$ch = curl_init("http://api_products:8001/products");

$postData = [
    "product_name" => $nom,
    "price" => $prix,
    "bio" => $bio,
    "producteur" => $producteur
];

// Si on ajoute un nouveau producteur
if ($producteur == "nouveau") {
    $postData["producteur_nom"] = $producteur_nom;
    $postData["producteur_prenom"] = $producteur_prenom;
    $postData["producteur_ville"] = $producteur_ville;
}

// Ajout de l'image si elle existe
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $postData["image"] = new CURLFile(
        $_FILES['image']['tmp_name'],
        $_FILES['image']['type'],
        $_FILES['image']['name']
    );
}

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
curl_close($ch);

// Décodage de la réponse JSON
$data = json_decode($response, true);

// Vérification du statut
if (isset($data['status']) && $data['status'] === "Success") {
    echo "<script>
        alert('Produit ajouté avec succès !');
        window.history.back();
    </script>";
} else {
    echo "<script>
        alert('Erreur lors de l\\'ajout du produit.');
        window.history.back();
    </script>";
}
```

> **Preuves de fonctionnement :** prévois trois cas depuis l'interface : ajout avec un producteur existant, ajout avec un nouveau producteur, puis ajout avec une image. Pour le dernier cas, montre également que l'image s'affiche sur la page d'accueil.

![](images/visa_3/ajout_producteur_existant.png)
![](images/visa_3/ajout_producteur_nouveau_avec_image.png)
![](images/visa_3/ajout_verifiee.png)

Dans tous les cas, qu'il s'agisse d'un échec ou d'une réussite, on revient sur la page d'ajout de produit. On peut ensuite consulter la page d'accueil pour vérifier que le produit a bien été ajouté. 

## Points de vigilance

La séparation du projet en plusieurs conteneurs Docker implique de bien vérifier la communication entre les différents services. Les API doivent utiliser le nom du service MariaDB (mariadb) pour se connecter à la base de données, et les pages PHP doivent utiliser les noms des services API (api_auth et api_products). Il ne faut pas utiliser localhost pour communiquer entre les conteneurs, car cela désigne le conteneur lui-même.

Les API utilisent également des dépendances Python qui doivent être présentes dans leur fichier requirements.txt. Par exemple, python-multipart est nécessaire pour recevoir les formulaires contenant des fichiers avec FastAPI. Après une modification des dépendances, il faut reconstruire l'image Docker du service concerné pour que les changements soient pris en compte.

La gestion des images demande aussi une attention particulière. Comme les images sont envoyées depuis l'API des produits, le dossier dans lequel elles sont enregistrées doit être partagé entre les conteneurs api_products et web. Il faut donc vérifier que les deux services utilisent bien le même volume Docker et que les permissions permettent à l'API d'écrire les fichiers.

Améliorations possibles

Plusieurs améliorations pourraient être apportées à cette architecture afin d'améliorer sa sécurité et ses performances :
- Sécurisation des communications : actuellement, les communications entre les services reposent sur le réseau Docker. Pour un déploiement plus sécurisé, il serait possible de mettre en place HTTPS avec des certificats TLS, notamment pour les échanges qui transitent par des réseaux non maîtrisés. Il faudrait également sécuriser les accès aux API afin qu'elles ne puissent pas être utilisées librement.
- Sécurisation des mots de passe : les mots de passe ne devraient pas être stockés directement dans la base de données. Il serait préférable d'utiliser un algorithme de hachage adapté.
- Séparation des données producteurs : actuellement, les informations des producteurs sont récupérées à travers l'API des produits. Il serait possible de créer une API dédiée aux producteurs, permettant de récupérer leur liste, de les ajouter ou de les modifier indépendamment des produits. Cela éviterait notamment de récupérer plusieurs fois les mêmes producteurs à travers les résultats d'une jointure.
- Optimisation des requêtes : certaines opérations pourraient être améliorées en limitant les données récupérées depuis MariaDB et en utilisant des requêtes SQL plus ciblées. Par exemple, les filtres pourraient être directement appliqués dans les requêtes de l'API plutôt que de récupérer tous les produits avant de les filtrer dans PHP.


## Conclusion du VISA_3

Dans cette partie, l'architecture du projet a été modifiée afin de séparer davantage les différentes fonctionnalités. Le site Web conserve son rôle d'interface utilisateur, tandis que les traitements liés à l'authentification et à la gestion des produits sont désormais réalisés par deux API développées avec FastAPI.

La communication entre les différents services se fait à travers le réseau Docker. Les pages PHP utilisent cURL pour envoyer des requêtes aux API, qui communiquent ensuite avec MariaDB pour récupérer ou modifier les données. Cela permet de ne plus accéder directement à la base de données depuis les pages PHP.

L'API d'authentification gère la vérification des identifiants et la récupération du statut de l'utilisateur. L'API des produits permet quant à elle de récupérer, ajouter et supprimer des produits. L'ajout prend également en charge la création d'un nouveau producteur et l'envoi d'une image, qui est ensuite enregistrée dans un dossier partagé entre les conteneurs Web et API.

Enfin, plusieurs vérifications ont été réalisées à l'aide de requêtes cURL, des logs Docker et des logs MariaDB. Elles permettent de contrôler le fonctionnement des API, les échanges avec la base de données et les différentes opérations disponibles depuis l'interface Web.

Cette nouvelle organisation rend le projet plus modulaire et facilite la séparation entre l'interface, les traitements applicatifs et le stockage des données. Elle constitue également une base plus évolutive pour les prochaines versions.