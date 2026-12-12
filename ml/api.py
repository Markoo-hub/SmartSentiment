import os
from pathlib import Path

import joblib
from flask import Flask, jsonify, request

BASE = Path(__file__).resolve().parent
API_KEY = "ss-f8d577ffad40f69e0334aab736f5d01a4e6dbbde5118f818"

app = Flask(__name__)

def charger(nom):
    modele = joblib.load(BASE / nom)
    # Modèles entraînés avec scikit-learn 1.9, serveur en 1.7 :
    # on ajoute l'attribut que la version 1.7 attend.
    final = modele.steps[-1][1] if hasattr(modele, "steps") else modele
    if type(final).__name__ == "LogisticRegression" and not hasattr(final, "multi_class"):
        final.multi_class = "deprecated"
    return modele


modele_sentiment = charger("modele_sentiment.pkl")
modele_sarcasme = charger("modele_sarcasme.pkl")


def predire(modele, texte):
    probas = modele.predict_proba([texte])[0]
    i = probas.argmax()
    return str(modele.classes_[i]), round(float(probas[i]) * 100, 1)


def analyser(texte):
    sentiment, conf_s = predire(modele_sentiment, texte)
    sarcasme, conf_c = predire(modele_sarcasme, texte)
    return {
        "texte": texte,
        "sentiment": sentiment,
        "confiance_sentiment": conf_s,
        "sarcasme": sarcasme,
        "confiance_sarcasme": conf_c,
    }


def cle_valide():
    return request.headers.get("X-API-Key") == API_KEY


@app.route("/")
def accueil():
    return "API SmartSentiment OK"


@app.route("/predict", methods=["POST"])
def predict():
    if not cle_valide():
        return jsonify({"erreur": "non autorise"}), 401
    donnees = request.get_json(silent=True) or {}
    texte = str(donnees.get("texte", "")).strip()
    if not texte:
        return jsonify({"erreur": "champ 'texte' manquant"}), 400
    return jsonify(analyser(texte))


@app.route("/predict_batch", methods=["POST"])
def predict_batch():
    if not cle_valide():
        return jsonify({"erreur": "non autorise"}), 401
    donnees = request.get_json(silent=True) or {}
    textes = [str(t).strip() for t in donnees.get("textes", [])][:100]
    return jsonify({"resultats": [analyser(t) if t else None for t in textes]})


# Utilisé seulement en local (PythonAnywhere ignore ce bloc)
if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000)