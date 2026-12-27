# BUT3 R&T : SAE 5.01

## Développer et déployer un microservice dans un environnement virtualisé

<span style="font-size: 1.6em; color: gray;"><em>Compte rendu — VISA_5</em></span>

## Contexte

Le VISA_5 reprend le projet préparé lors du VISA_4. J'ai choisi la version 5b, qui consiste à reprendre entièrement l'architecture web du projet en passant de PHP à Flask et Jinja2 (moteur de templates).

Ce choix est motivé pour trois raisons :

- L'envie de maîtriser Flask pour mes projets personnels ;
- Son historique de vulnérabilités critiques ces derniers mois ;
- Une incompatibilité persistante avec PHP et une volonté de ne plus avoir à le côtoyer dans mes futurs projets.

Ce VISA modifie fondamentalement la mise en place du service web, qui passe d'un service tournant sous PHP à un service développé en Python.

## Partie V : Migration de PHP à Python Flask

### V.0. Remise à zéro du service web

Pour la faire court, on va laisser de côté le service web actuel et en créer un nouveau de 0. On renomme le dossier "web" en "web.old" et on l'ajoute au fichier **.gitignore**. 

Dans le fichier ``docker-compose.yaml``, on peut simplifier les volumes, avec la nouvelle structure de Flask. On met uniquement : ``./web:/app``

### V.1. Structure d'une application Flask et Dockerfile

La strcutre d'un projet Flask est assez normé et standartisé. En se basant sur le tutoriel de ``flask.palletsprojects.com``, on choisit la structure de dossier suivant : 

```
web/
├── Dockerfile
├── run.py
├── config.py
├── requirements.txt
└── app/
    ├── __init__.py
    ├── extensions.py
    │
    ├── main/
    │   ├── __init__.py
    │   └── routes.py
    │
    ├── auth/
    │   ├── __init__.py
    │   └── routes.py
    │
    ├── products/
    │   ├── __init__.py
    │   └── routes.py
    │
    ├── services/
    │   └── api_auth.py
    │   └── api_products.py
    │
    ├── templates/
    │   ├── base.html
    │   ├── main/
    │   ├── auth/
    │   └── products/
    │
    └── static/
        ├── css/
        ├── js/
        └── images/
```

Chaque dossier va avoir les fichiers correspondant à sa fonction. Le dossier **auth** pour les fichiers sur l'authentification, le dossier **products** pour les listes des produits disponibles, leur ajout et leur suppression, etc.

Le dossier **services** va "acceuillir" les fonctions sur la communication des APIs. 

En soit, on sépare toute les fonctions principales du service dans différent dossier avec leur rôle spécifique. Cette architecture permettra par la suite, d'être plus simple à faire évoluer et à le diagnostiquer/réparer en cas de problème ou de bug. 

---

Pour le fichier Dockerfile à la racine du dossier du service web, on reprend ce qui est écrit dans ceux des services APIs. A la différence que la commande utilisé pour lancé l'application on utilise ``gunicorn``. Gunicorn est un gestionnaire de processus WSGI tandis que Uvicorn est un serveur ASGI asynchrone — ils répondent à des besoins complémentaires plutôt qu'opposables. 

La commande d'exécution du programme est : ``givicorn run:app --bind 0.0.0.0:80``. Avec **run** étant le fichier à rechercher et **app** la variable a sélectionner. 

Dans le fichier requirement.txt, on met les dépendances suivantes : Flask, gunicorn, requests. On va ajouter d'autre dépendance par la suite. 

### V.2. Création du service web de base

Dans le fichier ``run.py``, on ajoute les lignes suivante : 

```python
from app import create_app

app = create_app()

if __name__ == "__main__":
    app.run(debug=True, host="0.0.0.0", port=8000)
```

Le if permet de lancer un serveur de développement sur l'ordinateur local. Pour voir les modifications petit à petit, c'est beaucoup plus pratique que constamment faire un git push et git pull sur le serveur "de prod" (qui héberge le site-web proprement). 

---

Dans le fichier ``app/__init__.py``, on ajoute : 

```python
from flask import Flask

def create_app():
    app = Flask(__name__)

    from app.main import main
    app.register_blueprint(main)

    return app
```

---

Dans le fichier ``app/main/__init__.py``, on ajoute : 

```python
from flask import Blueprint

main = Blueprint("main", __name__)

from app.main import routes
```

---

Dans le fichier ``app/main/routes.py``, on ajoute : 

```python
from app.main import main

@main.route("/")
def index():
    return "Hello World !"  
``` 

---

Pour faire simple, Docker va exécuter la commande renseignée dans le Dockerfile afin de démarrer l'application avec **Gunicorn**. Cette commande indique à Gunicorn de récupérer la variable `app` du fichier `run.py`, situé à la racine du service web.

Cette variable est initialisée grâce à la fonction `create_app()`, qui se charge de créer l'application Flask. Lors de cette création, on importe le Blueprint `main`, qui regroupe les différentes routes de notre application, puis on l'enregistre dans l'instance Flask.

On obtient donc une application Flask fonctionnelle, avec ses différentes routes accessibles depuis le navigateur. Pour le moment, seule la route `/` est définie et renvoie simplement le texte « Hello World ! ». Les autres fonctionnalités seront ajoutées progressivement dans leurs propres Blueprints.

---

> Comme on peut le voir dans la capture suivante, on retrouve notre "Hello World !" à la racine du site web. 
> ![](images/visa_5/hello_world_racine_base.png)

### V.3. Création des templates et mise à jour de la charte graphique

