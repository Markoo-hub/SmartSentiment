from pathlib import Path

import joblib
import pandas as pd
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import classification_report
from sklearn.model_selection import StratifiedKFold, cross_val_score, train_test_split
from sklearn.pipeline import make_pipeline, make_union

BASE = Path(__file__).resolve().parent

JEUX = {
    "sentiment": ("sentiment_dataset.xlsx", "Sentiment"),
    "sarcasme":  ("sarcasm_dataset.xlsx",   "Sarcasm"),
}


def creer_modele():
    return make_pipeline(
        make_union(
            TfidfVectorizer(analyzer="word", ngram_range=(1, 2), sublinear_tf=True,
                            strip_accents="unicode", lowercase=True,
                            token_pattern=r"(?u)\b\w+\b"),
            TfidfVectorizer(analyzer="char_wb", ngram_range=(2, 5), sublinear_tf=True,
                            strip_accents="unicode", lowercase=True, min_df=2),
        ),
        LogisticRegression(max_iter=2000, C=5, class_weight="balanced"),
    )


for nom, (fichier, colonne) in JEUX.items():
    df = pd.read_excel(BASE / fichier)
    df = df.dropna(subset=["Text", colonne]).drop_duplicates("Text")
    df["Text"] = df["Text"].astype(str).str.strip()
    df[colonne] = df[colonne].astype(str).str.strip().str.lower().str.replace(r"\.0$", "", regex=True)

    print(f"\n===== {nom} : {len(df)} lignes =====")
    print(df[colonne].value_counts())

    plus_petite_classe = df[colonne].value_counts().min()
    k = min(5, plus_petite_classe)
    if k >= 2:
        scores = cross_val_score(creer_modele(), df["Text"], df[colonne],
                                 cv=StratifiedKFold(k, shuffle=True, random_state=42),
                                 scoring="f1_macro")
        print(f"Score réel (validation croisée {k} plis) : {scores.mean():.2f} ± {scores.std():.2f}")

    X_train, X_test, y_train, y_test = train_test_split(
        df["Text"], df[colonne], test_size=0.2, random_state=42, stratify=df[colonne])
    modele = creer_modele().fit(X_train, y_train)
    print(classification_report(y_test, modele.predict(X_test)))

    creer_modele().fit(df["Text"], df[colonne])
    final = creer_modele().fit(df["Text"], df[colonne])
    joblib.dump(final, BASE / f"modele_{nom}.pkl")
    print(f"-> modele_{nom}.pkl enregistré (entraîné sur toutes les lignes)")