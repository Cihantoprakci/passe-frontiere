# Passe-Frontière

Application web pour les frontaliers de Haute-Savoie qui travaillent à Genève. Elle dit chaque matin s'il vaut mieux prendre la voiture ou le Léman Express, avec le retard estimé à chaque douane.

Projet réalisé pour le module Booster Portfolio, B2 développement web, MyDigitalSchool Annecy.

Site en ligne : https://passe-frontiere.ctdigitalweb.com

## Fonctionnalités

- Tableau de bord : train ou voiture, en comparant les heures d'arrivée (attente du train comprise), pour l'aller vers Genève et pour le retour (affiché d'office à partir de 13 h)
- Les 6 douanes du Genevois avec leur retard actuel, dans les 2 sens
- Fiche de chaque douane avec le retard moyen heure par heure sur les 5 dernières semaines, dans les 2 sens
- Prochains trains entre Genève-Cornavin et 5 gares, à l'aller et au retour
- Trajet de porte à porte : les meilleurs trajets en train, tram, bus et marche entre deux adresses ou arrêts, étape par étape, comparés à la voiture avec le trafic et la douane
- Trajet habituel (gare, douane, heure de départ) choisi sans compte, gardé dans le navigateur ; repris dans le compte à l'inscription
- Compte utilisateur : alertes par e-mail quand une douane bouchonne
- Connexion par un lien reçu par e-mail (15 minutes, une seule fois), ou par mot de passe pour ceux qui en ont choisi un
- Adresse e-mail confirmée par un lien avant tout envoi d'alerte
- Application installable sur téléphone (manifest et service worker)

## Comment le retard est calculé

Il n'existe pas de donnée officielle sur l'attente aux douanes. L'application demande à TomTom le temps d'un vrai trajet par douane (de 5 à 13 km, d'une commune française à une commune suisse, par exemple d'Annemasse à Chêne-Bougeries pour Moillesulaz), avec et sans trafic. Le trajet doit passer à moins de 100 m de la douane, ce qui empêche TomTom de prendre un autre passage. La différence donne le retard. Les 2 sens sont mesurés : vers Genève et vers la France.

Pour rester dans le gratuit de TomTom (20 000 appels par mois), la mesure se fait toutes les 15 minutes aux heures de pointe des jours de semaine (6 h à 10 h vers Genève, 15 h 30 à 19 h 30 vers la France), une fois par heure le reste de la journée et jamais entre 22 h et 6 h. Cela fait environ 9 100 appels par mois (`src/Service/MeasureSchedule.php`). Si TomTom échoue, chaque appel est réessayé une fois, et un sens dont le dernier relevé a plus de 55 minutes est rattrapé au quart d'heure suivant.

Un relevé de plus de 75 minutes n'est plus utilisé pour le conseil : la page affiche alors l'heure de la dernière mesure. Les anciens relevés sur un tronçon de 1 km (avant le 11 décembre 2026) n'ont pas de sens et ne sont plus utilisés.

Pour vérifier les trajets après un changement (12 appels TomTom, rien n'est enregistré) :

```bash
php bin/console app:check-routes
```

## Pour Google

- `/sitemap.xml` liste les pages utiles et les douanes actives (`src/Controller/SitemapController.php`). `public/robots.txt` indique son adresse : à changer si le domaine change.
- Chaque page donne son adresse de référence (`canonical`) sans le sens, le jour ou la gare.
- Les pages de compte, de connexion et de réglages sont en `noindex` (bloc `indexing`).

## Compteur de visites

- Sans cookie, sans adresse IP, sans service extérieur : la table `visit_count` garde seulement un total par jour, par page et par provenance (`src/EventListener/VisitListener.php`).
- Une visite est une page ouverte en venant d'ailleurs que du site. Les robots connus et l'administrateur ne sont pas comptés.
- Les chiffres sont sur `/mon-compte/visites`, réservée aux comptes `ROLE_ADMIN` :

```bash
php bin/console app:make-admin adresse@exemple.fr
```

## Le design

- L'arche jaune vient de la douane de Bardonnex : elle est dans le logo, sur la course de l'accueil et devant chaque file.
- Le décor montre les vraies montagnes vues de la rade de Genève (Salève, Môle, Mont-Blanc), en 4 images : aube, jour, soir et nuit (`assets/images/paysage-*.webp`). Elles n'ont pas de ciel : il est peint en CSS, et le soleil se lève derrière. L'arche est en 2 plans (`arche-fond` et `arche-devant`) pour que le train passe dedans. Le jet d'eau est une image que le vent étire, avec des gouttes qui montent et retombent (`assets/controllers/jet_controller.js`). La lumière suit le lever et le coucher du soleil (`src/Twig/SkyExtension.php`), et la pluie ou la neige tombent quand la météo l'annonce.
- La course de l'accueil utilise les vrais temps : le train attend son départ, la voiture attend à la douane, et tout s'arrête quand le premier arrive.
- Une petite voiture dans une file vaut une minute de retard, 20 au plus.
- Mode sombre automatique, et aucune animation si le téléphone demande de les réduire.

## Technologies

- PHP 8.4, Symfony 7.4, Twig
- Doctrine ORM, MySQL 8.4
- AssetMapper, Stimulus, CSS sans framework
- PHPUnit

## API utilisées

| Donnée | Source |
| --- | --- |
| Horaires des trains, trams et bus, recherche d'arrêts | [transport.opendata.ch](https://transport.opendata.ch) |
| Trafic aux douanes, trajet en voiture | [TomTom Routing API](https://developer.tomtom.com) |
| Adresses en France | [Géoplateforme de l'IGN](https://geoservices.ign.fr) |
| Adresses en Suisse | [geo.admin.ch](https://api3.geo.admin.ch) |
| Météo | [Open-Meteo](https://open-meteo.com) |
| Taux euro / franc | [Frankfurter](https://frankfurter.dev) |

Seule TomTom demande une clé (gratuite).

## Installation en local

Il faut PHP 8.4, Composer, Docker et la [CLI Symfony](https://symfony.com/download) (facultative).

```bash
git clone https://github.com/Cihantoprakci/passe-frontiere.git
cd passe-frontiere
composer install
```

Lancer MySQL et Mailpit :

```bash
docker compose up -d
```

Créer le fichier `.env.local` :

```
APP_SECRET=une_chaine_au_hasard
CRON_TOKEN=une_autre_chaine_au_hasard
TOMTOM_API_KEY=ta_cle_tomtom
```

Créer la base et charger les données de départ (6 douanes et 5 semaines de relevés) :

```bash
php bin/console doctrine:migrations:migrate -n
php -d memory_limit=1G bin/console doctrine:fixtures:load -n --no-debug
```

Les fixtures créent environ 20 000 relevés, d'où la limite de mémoire plus haute.

Lancer le serveur :

```bash
symfony serve
```

ou sans la CLI Symfony :

```bash
php -S 127.0.0.1:8000 -t public
```

Le site est sur http://localhost:8000 et les e-mails envoyés arrivent dans Mailpit sur http://localhost:8025.

## Variables d'environnement

| Variable | Rôle |
| --- | --- |
| `DATABASE_URL` | Connexion MySQL |
| `MAILER_DSN` | Serveur SMTP pour les alertes |
| `MAILER_FROM` | Adresse d'envoi des alertes |
| `TOMTOM_API_KEY` | Clé de l'API TomTom |
| `CRON_TOKEN` | Protège l'adresse appelée par la tâche planifiée |

Les vraies valeurs vont dans `.env.local`, qui n'est pas envoyé sur GitHub.

## Relevé toutes les 15 minutes

En local, avec la commande :

```bash
php bin/console app:record-borders
```

En ligne, une tâche planifiée appelle toutes les 15 minutes :

```
https://passe-frontiere.ctdigitalweb.com/cron/releve?token=VOTRE_CRON_TOKEN
```

Chaque appel enregistre un relevé par douane et par sens à mesurer à ce moment-là, puis envoie les alertes qui doivent partir. Un deuxième appel moins de 10 minutes après le premier n'enregistre rien. Une alerte qui commence le matin surveille le sens vers Genève, une alerte qui commence l'après-midi le sens vers la France.

## Mise en ligne

Le site est hébergé chez IONOS (hébergement mutualisé, PHP 8.4, MariaDB). Son adresse est fixée dans `trusted_hosts` (`config/packages/framework.yaml`) : à changer si le domaine change. Le sous-domaine pointe sur le dossier `public`.

Première installation sur le serveur :

```bash
git clone https://github.com/Cihantoprakci/passe-frontiere.git
cd passe-frontiere
```

Créer le fichier `.env.local` avec `APP_ENV=prod`, `APP_DEBUG=0` et les variables listées plus haut, puis :

```bash
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate -n
php bin/console asset-map:compile
php bin/console cache:clear
```

La dernière migration ajoute les 6 douanes. En production il n'y a pas de fixtures : l'historique se remplit avec les vrais relevés.

Pour une mise à jour :

```bash
git pull
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate -n
php bin/console asset-map:compile
php bin/console cache:clear
```

## Tests

Les tests fonctionnels utilisent une base MySQL à part (`passe_frontiere_test`). Les appels aux APIs sont simulés (`tests/FakeApi.php`).

```bash
php bin/console doctrine:database:create --env=test
php bin/phpunit
```

Ils couvrent les pages, le conseil train/voiture, le relevé, les alertes, la confirmation de l'e-mail, le mot de passe oublié, la limite de tentatives de connexion et les droits sur les alertes.

## Crédits

- Photo de la douane de Bardonnex : Henk Monster, CC BY 3.0, Wikimedia Commons
- Photo de la douane de Moillesulaz : Enrique Íñiguez Rodríguez, CC BY-SA 3.0, Wikimedia Commons
- Icônes : [Lucide](https://lucide.dev)
- Police : Mona Sans, GitHub
- Carte (frontière et lac) : contributeurs OpenStreetMap
- Décors, train, voitures, arche, nuages et jet d'eau : images générées avec Gemini, puis détourées. Le contour des montagnes suit le relief de l'IGN (RGE ALTI)

## Auteur

Cihan Toprakci
