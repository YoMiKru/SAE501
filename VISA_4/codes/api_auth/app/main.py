import fastapi
import pymysql
import pydantic
import os
import jwt
from datetime import datetime, timedelta, timezone

JWT_SECRET = os.getenv("JWT_SECRET")
JWT_ALGORITHM = os.getenv("JWT_ALGORITHM")
JWT_EXPIRE_MINUTE = os.getenv("JWT_EXPIRE_MINUTE")

app = fastapi.FastAPI()

# Define a User model for the login endpoint
class User(pydantic.BaseModel):
    username: str
    password: str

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

def generate_token(user:str, role:str) -> str:
    print(f"LOG : Génération du token pour {user} avec le role {role}")

    now:datetime = datetime.now(timezone.utc)

    payload:dict = {"user":user, 
                         "role":role,
                         "iat":now,
                         "exp":now + timedelta(minutes=30)
                         }
    print(f"LOG : Création du payload réussi : {payload}")
    
    encoded_payload:str = jwt.encode(payload=payload, key=JWT_SECRET, algorithm=JWT_ALGORITHM)
    print(f"LOG : Token encodé : {encoded_payload}")

    return(encoded_payload)

# Simple endpoint to test the API
@app.get("/helloworld")
async def read_root():
    return {"message": "Hello World"}

@app.get("/login")
async def login():
    return {"message": "Login endpoint"}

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

    except Exception as e:
        print(f"LOG : {e}")
        raise fastapi.HTTPException(status_code=401, detail="Invalid username or password")

    finally:
        bdd.close()
    
    if result["Email"] == user.username and result["Pass"] == user.password:
        # on doit créer la fonctio

        response = {"status": "Success", 
                    "user": result["Email"], 
                    "admin": result["Statut"], 
                    "token": generate_token(user=user.username, role=result["Statut"])
                    }
        
        print(f"LOG : {response}")
    else:
        print(f"LOG : Erreur lors de l'obtention du résultat, voici la réponse : {result}")
    
    return response

