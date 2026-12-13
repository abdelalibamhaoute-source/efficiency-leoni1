# Efficiency LEONI

Application web de calcul et de suivi de l'**efficience** des lignes de production
(faisceaux et câblage). Elle permet à chaque équipe de calculer son efficience à partir des
références produits fabriquées, puis à la direction de suivre les résultats dans le temps.

## Fonctionnalités

- **Calcul d'efficience** par équipe : références, quantités, nombre d'opérateurs, temps de travail, objectif.
- **Aperçu avant envoi** : l'efficience estimée s'affiche pendant la saisie (indicatif ; la valeur officielle est calculée par le serveur).
- **Historique** filtrable (équipe, statut, période, recherche) et suppression par équipe et période (administrateurs).
- **Tableau de bord**, **statistiques** globales et par équipe, **comparaison** des équipes.
- **Administration** : équipes, références (temps gamme), utilisateurs, activation et désactivation des comptes.
- **Rôles** :
  - *administrateur* : accès complet ;
  - *shift leader* : ses propres calculs et les statistiques de son équipe uniquement.

## Règle de calcul

```
Efficience (%) = Σ (quantité × temps gamme) ÷ (nombre d'opérateurs × temps de travail) × 100
Statut : « au-dessus » si efficience ≥ objectif, sinon « en-dessous ».
```

Les valeurs sont figées dans l'historique au moment du calcul : une modification ultérieure
d'un temps gamme n'altère pas les résultats passés.
**À confirmer avec le métier** : les temps gamme et le temps de travail doivent être exprimés dans la même unité.

## Architecture

| Couche | Technologies |
|---|---|
| Backend | Laravel 12 (PHP 8.2+), API REST, authentification par jetons Sanctum, rôles et permissions (spatie/laravel-permission) |
| Frontend | React 19, React Router 7, Bootstrap 5.3, thème `resources/css/app.css`, Recharts, Framer Motion |
| Build | Vite 7, laravel-vite-plugin |
| Tests | PHPUnit 11 (backend), Vitest 5 + Testing Library (frontend) |

## Installation (développement)

```bash
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite          # SQLite par défaut
php artisan migrate
php artisan db:seed                     # crée l'administrateur initial (voir ci-dessous)
npm install
npm run dev                             # ou npm run build pour la production
php artisan serve
```

## Variables d'environnement importantes

| Variable | Rôle | Valeur recommandée |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | Environnement et affichage des erreurs | `production` / `false` |
| `APP_TIMEZONE` | Fuseau des dates saisies et affichées | `Africa/Casablanca` |
| `SANCTUM_TOKEN_EXPIRATION` | Durée de vie des jetons API, en minutes | `720` (une équipe) |
| `ADMIN_INITIAL_EMAIL` | E-mail de l'administrateur créé par `db:seed` | e-mail de l'équipe |
| `ADMIN_INITIAL_PASSWORD` | Mot de passe initial (vide = généré et affiché une fois) | à définir hors du dépôt |

## Données de démonstration

`php artisan db:seed` crée les équipes (`ligne 01`…`caroussel 1`), les références avec leur temps gamme,
les rôles et permissions, l'administrateur initial et, hors production uniquement, deux comptes shift leader.
**Aucun mot de passe n'est versionné dans le dépôt.** Les mots de passe générés sont affichés une seule fois dans la console :
notez-les ou changez-les immédiatement.

## Tests

```bash
php artisan test        # PHPUnit : authentification, périmètre des statistiques, règle de calcul
npm test                # Vitest : formules, formatage, aperçu d'efficience, accessibilité du formulaire de connexion
npm run build           # vérification de la compilation du frontend
```

## Sécurité : points de vigilance

- Connexion limitée à 5 tentatives par minute et par couple IP + e-mail (limiteur `login`).
- Un visiteur anonyme ne peut pas savoir qu'un compte est désactivé sans connaître son mot de passe.
- Les jetons expirent après `SANCTUM_TOKEN_EXPIRATION` minutes ; une réponse 401 ramène l'utilisateur à l'écran de connexion.
- Les routes de test d'accès ont été retirées de l'API.
- Le HTTPS est forcé en production (`URL::forceScheme`).
- Les jetons sont conservés dans le `localStorage` du navigateur : déployer avec HTTPS et une politique de sécurité du contenu (CSP) stricte.

## Limites connues

- La recherche des références « par 4 derniers caractères » utilise `SUBSTR` sous SQLite et `RIGHT` sous MySQL/PostgreSQL.
- Les données saisies avant le passage à `APP_TIMEZONE=Africa/Casablanca` doivent être contrôlées (voir le rapport d'audit).
- Pas encore de journal d'audit des suppressions d'historique : prévoir une sauvegarde avant toute purge.

## Licence

Code interne. Le framework Laravel est distribué sous licence MIT.
