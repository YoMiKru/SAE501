from app.main import main
from flask import render_template

@main.route("/")
def index():
    return render_template("index.html")

@main.route("/product")
def product():
    return "Hello World from Product !"

@main.route("/auth")
def auth():
    return "Hello World from auth !"