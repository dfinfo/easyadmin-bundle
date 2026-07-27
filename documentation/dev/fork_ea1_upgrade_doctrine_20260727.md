# Fork EA 1 — que faut-il modifier pour monter Doctrine ?

**Date** : 2026-07-27
**Contexte** : le déploiement par `composer.lock` versionné impose `--ignore-platform-req=php`, parce que 3 packages du lock déclarent une contrainte PHP excluant 8.3. Le blocage remonte à EasyAdmin 1.x.
**Question** : que faut-il changer dans EA 1 pour débloquer Doctrine et Doctrine Extensions ? Un fork est-il la bonne réponse, et peut-on y brancher les 32 apps ?

---

## 1. Résumé exécutif

**Oui, et le chantier est petit** — nettement plus petit que la migration EasyAdmin planifiée (option C).

Trois conclusions :

1. **La cible n'est pas le dernier ORM, c'est ORM 2.9.6.** Il déclare `php ^7.1 || ^8.0`, reste sous le seuil `>=2.10` interdit par `gedmo/doctrine-extensions` 3.2, et garde **DBAL 2.13**. Résultat : ni migration DBAL 3, ni montée de gedmo, ni Symfony 5.
2. **Le fork existe déjà** : `dfinfo/easyadmin-bundle` (github.com/dfinfo/easyadmin-bundle), même namespace que l'upstream, 4 commits. Il n'y a rien à créer, seulement à modifier.
3. **Le coût réel** : ~6 lignes de contraintes dans le `composer.json` du fork, **2 fichiers de code** dans le fork, et **11 fichiers** ailleurs dans le périmètre (renommage mécanique d'un namespace).

Ce chantier fait disparaître les 3 packages fautifs et supprime le besoin de `--ignore-platform-req=php`.

---

## 2. La cible Doctrine

Choix de la version d'ORM, en partant des métadonnées Packagist :

| Version ORM | `php` | `doctrine/common` | `persistence` | `dbal` | Retenue |
|---|---|---|---|---|---|
| 2.7.5 (actuelle) | `^7.1` ❌ | `^2.11 \|\| ^3.0` | `^1.3.3 \|\| ^2.0` | `^2.9.3` | — |
| 2.8.5 | `^7.2 \|^8.0` | `^3.0.3` | `^2.2` | `^2.10.0` | possible |
| **2.9.6** | `^7.1 \|\|^8.0` | `^3.0.3` | `^2.2` | `^2.13.0` | ✅ **cible** |
| 2.10.5 | `^7.1 \|\|^8.0` | `^3.0.3` | `^2.2` | `^2.13.1 \|\| ^3.1.1` | ❌ gedmo |
| 2.20.13 | `^8.1` | `^3.0.3` | `^2.4 \|\| ^3` | — | ❌ gedmo + PHP |

`gedmo/doctrine-extensions` v3.2.0 déclare `conflicts doctrine/orm >=2.10`. Rester en **2.9.6** évite ce conflit — et gedmo 3.2 accepte déjà `doctrine/common ^2.13 || ^3.0` et `php ^7.2 || ^8.0` : **il n'a pas besoin de bouger**. Idem pour `stof/doctrine-extensions-bundle` v1.7.2 (`php ^7.1.3 || ^8.0`, `gedmo ^2.3.4 || ^3.0.0`).

Cible complète :

| Package | Actuel | Cible | Commentaire |
|---|---|---|---|
| `doctrine/orm` | 2.7.5 | **2.9.6** | sort du `php ^7.1` |
| `doctrine/common` | 2.13.3 | **^3.0.3** | contrainte racine des apps à changer |
| `doctrine/persistence` | 1.3.8 | **^2.2** | supprime `Doctrine\Common\Persistence\*` |
| `doctrine/doctrine-bundle` | 1.12.13 | **2.7.2** | `php ^7.1\|\|^8.0`, `symfony/framework-bundle ^4.4\|\|^5.4\|\|^6.0` |
| `doctrine/doctrine-cache-bundle` | 1.4.0 | **supprimé** | plus requis par doctrine-bundle 2.x |
| `doctrine/dbal` | 2.13.9 | **inchangé** | DBAL 3 non nécessaire |
| `gedmo/doctrine-extensions` | 3.2.0 | **inchangé** | grâce au plafond ORM 2.9 |
| `pagerfanta/pagerfanta` | 2.1.3 | **2.7.3** | indépendant, déjà validé en dry-run |
| `easycorp/easyadmin-bundle` | 1.17.25 | **`dfinfo/easyadmin-bundle`** | le fork |

`doctrine-bundle` **2.7.2** est la clé : c'est la dernière version 2.x qui accepte encore `symfony/framework-bundle ^4.4`. Au-delà (2.8+), Symfony 5.4 devient obligatoire.

---

## 3. Ce qu'il faut modifier dans le fork

### 3.1 `composer.json`

Contraintes actuelles (héritées d'EA 1.17, jamais retouchées) :

```json
"require": {
    "php": ">=5.3.0",
    "doctrine/cache": "~1.5",
    "doctrine/dbal": "~2.3",
    "doctrine/doctrine-bundle": "~1.2",      ← LE verrou
    "doctrine/orm": "~2.3",
    "pagerfanta/pagerfanta": "~1.0,>=1.0.1|~2.0",
    ...
},
"conflict": {
    "symfony/http-kernel": ">=5.0"           ← le verrou Symfony
}
```

Modifications nécessaires :

| Clé | Avant | Après | Raison |
|---|---|---|---|
| `doctrine/doctrine-bundle` | `~1.2` | `^1.2 \|\| ^2.0` | **seule modification indispensable** |
| `doctrine/orm` | `~2.3` | `^2.3` | `~2.3` = `>=2.3 <3.0`, déjà bon — cosmétique |
| `doctrine/dbal` | `~2.3` | `^2.3 \|\| ^3.0` | anticipation, non requis |
| `doctrine/cache` | `~1.5` | `^1.5 \|\| ^2.0` | anticipation (voir 3.2) |
| `php` | `>=5.3.0` | `^7.2 \|\| ^8.0` | hygiène, sans effet sur la résolution |
| `replace` | absent | `{"easycorp/easyadmin-bundle": "1.17.25"}` | **indispensable au branchement** (voir §5) |

`~2.3` sur l'ORM autorise déjà 2.9.6 : le seul verrou dur est bien `doctrine-bundle ~1.2`.

### 3.2 Code du fork

Surface Doctrine du bundle : **110 fichiers PHP / 8 521 lignes**, dont 11 touchent Doctrine. Les API employées sont stables (`Mapping\ClassMetadata`, `QueryBuilder`, `EntityManager`, `Tools\Pagination\CountWalker`, `DBAL\Types\Type`) — aucun appel supprimé par DBAL 3 (`fetchAll`, `executeUpdate`… : zéro occurrence).

Deux fichiers de production à corriger, `Doctrine\Common\Persistence\*` → `Doctrine\Persistence\*` :

| Fichier | Classe |
|---|---|
| `src/Configuration/MetadataConfigPass.php` | `Persistence\ManagerRegistry` |
| `src/Router/EasyAdminRouter.php` | `Persistence\Proxy` |

Plus 5 fichiers de tests/fixtures (`tests/Fixtures/AppTestBundle/DataFixtures/ORM/*`, `tests/Form/Type/EasyAdminAutocompleteTypeTest.php`).

Points vérifiés sans impact :

- `Doctrine\Bundle\DoctrineBundle\Registry` (2 fichiers) — toujours présent en doctrine-bundle 2.7.
- `Doctrine\Common\Cache\FilesystemCache` (`src/Cache/CacheManager.php` + `legacy/`) — déprécié mais présent dans `doctrine/cache` 1.13, que l'ORM 2.9 tire encore. À traiter seulement si on passe à `doctrine/cache` 2.
- `Mapping\ClassMetadataInfo` (`Form/Guesser/MissingDoctrineOrmTypeGuesser.php`) — encore là sur toute la branche 2.x.

---

## 4. Impact hors du fork

Le passage à `persistence` 2 supprime le namespace `Doctrine\Common\Persistence\*`. Recensement sur les 32 apps + les bundles installés (hors `vendor/`, hors bundles dépréciés non installés) :

| Emplacement | Fichiers |
|---|---|
| Fork EA (`src/`) | 2 |
| `dfinfo-cauepilote-cp-bundle` | 1 |
| CAUE31, CAUE34, CAUE67 (2 chacune) | 6 |
| CAUE11, CAUE47, CAUE61, CAUE94 (1 chacune) | 4 |
| **Total production** | **13** |

Classes concernées : `Persistence\ManagerRegistry` (10), `Persistence\ObjectManager` (6), `Persistence\Proxy` (1), `Persistence\Mapping\ClassMetadata` (1). Le correctif est un renommage d'import — `Doctrine\Common\Persistence\X` → `Doctrine\Persistence\X`.

Deux points rassurants :

- **`Doctrine\Common\Collections` n'est pas concerné** (161 fichiers dans le périmètre) : `doctrine/collections` est un package distinct, inchangé.
- Aucune occurrence de `Doctrine\Common\Util`, `Doctrine\Common\Inflector`, `->merge(` ni `ClassMetadataInfo` hors du fork.

Contraintes Doctrine déclarées par les bundles maison : seul `dfinfo-multifilter` (déprécié, **non installé** — c'est `multi-filter-bundle` qui l'est) déclare `doctrine/orm ^2.5`, compatible. Aucun autre bundle ne contraint Doctrine.

---

## 4 bis. Le fork est-il à jour ? (vérifié le 2026-07-27)

**Oui.** EasyAdmin 1.x est figé : dernière version publiée **v1.17.25, le 11/02/2021**, aucune depuis (l'upstream est passé à EA 2/3/4).

Comparaison du fork (HEAD) au tarball officiel `EasyCorp/EasyAdminBundle` v1.17.25 : **un seul fichier diffère**, d'une seule ligne — `src/Twig/EasyAdminTwigExtension.php` :

```php
- if (method_exists($templateParameters['value'], '__toString')) {
+ if ($templateParameters['value'] && method_exists($templateParameters['value'], '__toString')) {
```

Le reste des écarts porte sur des fichiers de développement (`.travis.yml`, `.php_cs`, `phpunit.xml.dist`, `appveyor.yml`…) que le dist Composer n'embarque pas, et sur `composer.json`.

**Découverte importante** : ce correctif est aujourd'hui appliqué **à la main dans les `vendor/`**, en ordre dispersé.

| Environnement | État de `EasyAdminTwigExtension.php` |
|---|---|
| **prod2** — 12 apps, PHP 8.3 | **patché sur les 12**, identique au fork |
| **prod1** — 20 apps, PHP 7.4 | upstream pur sur les 20 (patch non nécessaire en 7.4) |
| **local** — 32 apps | 24 identiques au fork, **5 variantes bancales** (CAUE11, 54, 56, 67, 83 — les deux instructions collées sur une ligne), **3 non patchées** (CAUE13, CAUE33, CAUE61) |

Un `composer install` écrase ce patch : il doit donc être réappliqué après chaque déploiement sur prod2, faute de quoi PHP 8.3 lève une erreur sur la valeur nulle.

**C'est un argument autonome en faveur du fork**, indépendant de Doctrine : il transforme une retouche manuelle de `vendor/` sur 12 serveurs en un package versionné, et aligne les 32 apps sur une seule variante.

## 5. Mécanique du fork et branchement des 32 apps

Le fork conserve le namespace `EasyCorp\Bundle\EasyAdminBundle\` (et `JavierEguiluz\…` en legacy). Les 23 imports directs d'`EasyAdminEvents` dans les 9 bundles métier **continuent de fonctionner sans modification**.

Le seul point à traiter : `dfinfo/easyadmin-extensions-bundle` requiert `easycorp/easyadmin-bundle: ^v1.17`. Deux options :

| Option | Effet | Verdict |
|---|---|---|
| **`replace` dans le fork** | le fork déclare remplacer `easycorp/easyadmin-bundle` 1.17.25 ; composer considère la contrainte satisfaite | ✅ recommandé — rien d'autre à modifier |
| Modifier `easyadmin-extensions` | il requiert `dfinfo/easyadmin-bundle` | ❌ couple les deux repos, complique le retour arrière |

Dans chaque app, le changement se réduit à :

```jsonc
// composer.json
"require": {
-   "easycorp/easyadmin-bundle": "^1.17",
+   "dfinfo/easyadmin-bundle": "^1.17",
    "doctrine/common": "^3.0.3",        // était ^2.13
},
"repositories": [
+   { "type": "vcs", "url": "https://github.com/dfinfo/easyadmin-bundle.git", "no-api": true }
]
```

L'URL en `https` + `no-api: true` suit la convention adoptée sur CAUE64 (cf. mémoire `composer-deploy-github-throttle-noapi`) : la clé SSH de root@prod2 n'est pas autorisée sur GitHub, seul le token `github-oauth` l'est.

**Retour arrière** : remettre `easycorp/easyadmin-bundle` dans le require et redéployer le lock précédent. Le fork étant un miroir à l'identique du namespace, aucune donnée ni configuration d'app n'est engagée.

---

## 6. Symfony 5.4 — état des lieux

Le fork porte un verrou explicite : `"conflict": {"symfony/http-kernel": ">=5.0"}`.

Points de rupture recensés dans les 110 fichiers du bundle :

| Rupture | Fichiers | Effort |
|---|---|---|
| `HttpKernel\Event\FilterControllerEvent` → `ControllerEvent` | `src/EventListener/ControllerListener.php` | trivial |
| `HttpKernel\Event\GetResponseForExceptionEvent` → `ExceptionEvent` | `src/EventListener/ExceptionListener.php` | trivial |
| `dispatch($nom, $event)` → `dispatch($event, $nom)` | 1 occurrence (`Controller/AdminController.php:139`) | trivial |
| `FrameworkBundle\Controller\Controller` → `AbstractController` | `src/Controller/AdminController.php` + `legacy/` | **le vrai coût** |
| `ContainerInterface` injecté | `Configuration/DesignConfigPass.php`, `NormalizerConfigPass.php` | à revoir |
| `twig/extensions` (abandonné, incompatible Twig 3) | filtre `humanize` dans 4 templates | contournable |

Le passage `Controller` → `AbstractController` est le seul point non mécanique : `Controller\AdminController` utilise `$this->get(...)` en container-aware, ce qui impose de déclarer un `getSubscribedServices()`. C'est circonscrit à un fichier (et son pendant legacy), mais c'est le fichier central du bundle.

**Le point important : ce chantier n'est pas un prérequis.** La cible Doctrine du §2 tient entièrement sur Symfony 4.4, grâce à `doctrine-bundle` 2.7.2. Les deux sujets peuvent être menés séparément — et rien n'oblige à faire Symfony 5.4 pour sortir du `--ignore-platform-req=php`.

---

## 7. Plan proposé

| Étape | Contenu | Portée | Risque |
|---|---|---|---|
| 1 | Fork : `replace` + `doctrine-bundle ^1.2 \|\| ^2.0` + les 2 fichiers `Persistence` | fork seul | faible |
| 2 | Tag `dfinfo/easyadmin-bundle` v1.17.26 | fork seul | nul |
| 3 | Renommer le namespace dans les 11 fichiers hors fork | 1 bundle + 7 apps | faible, mécanique |
| 4 | App pilote (ATD30 ou CAUE64) : bascule sur le fork, `common ^3.0.3`, `composer update --no-install` | 1 app | à recetter |
| 5 | Recette end-user (`/crawler-caue`) sur l'app pilote | 1 app | — |
| 6 | Généralisation aux 31 autres apps | 32 apps | faible après pilote |
| 7 | `pagerfanta` 2.7.3 (indépendant, peut être fait avant) | toutes | faible |

À l'issue de l'étape 6, les 3 packages `php ^7.x` ont disparu et `composer install` peut tourner sans `--ignore-platform-req=php`.

**Recette prioritaire** (là où EA touche Doctrine) : listes et pagination, recherche (`src/Search/QueryBuilder.php`, `Paginator.php`), formulaires d'association (`EntityTypeConfigurator`, `AutocompleteTypeConfigurator`), autocomplétion, et le type-guessing de formulaire.

---

## 8. Validation par résolution réelle (2026-07-27)

Test mené sur ATD30 via un `composer_test.json` temporaire (fork monté en repo `path`, supprimé depuis) — `composer update --no-install --no-scripts --dry-run`, **sans `--ignore-platform-req=php`**.

**La résolution passe.** L'objectif est donc atteint : le drapeau n'est plus nécessaire.

Deux variantes comparées :

| Package | Conservateur (`orm 2.9.*`) | Maximal (`orm ^2.7`) |
|---|---|---|
| `doctrine/orm` | **2.9.6** | 2.20.13 |
| `doctrine/persistence` | 2.5.7 | 3.4.5 |
| `doctrine/common` | 3.5.0 | 3.5.0 |
| `doctrine/collections` | **1.8.0 inchangé** | 2.6.0 |
| `doctrine/dbal` | **2.13.9 inchangé** | 2.13.9 |
| `doctrine/doctrine-bundle` | 2.5.7 | 2.7.2 |
| `doctrine/doctrine-cache-bundle` | **supprimé** | **supprimé** |
| `gedmo/doctrine-extensions` | **3.2.0 inchangé** | 3.13.0 |
| `pagerfanta/pagerfanta` | 2.7.3 | 2.7.3 |
| `symfony/*` | **4.4.51 inchangé** | 4.4.51 inchangé |
| Nb packages | 156 | 158 |

**Variante conservatrice retenue** (décision du 2026-07-27). Motif : `collections` 2.6 toucherait 161 fichiers du périmètre (types de retour stricts) et gedmo 3.13 modifierait des comportements de persistance — pour un gain nul sur l'objectif, puisque les deux variantes lèvent la contrainte PHP.

Conséquence : deux contraintes racine à poser dans le `composer.json` de chaque app, en plus de la bascule sur le fork :

```jsonc
"doctrine/common": "^3.0.3",   // était ^2.13
"doctrine/orm": "2.9.*",       // était ^2.7 — borne volontaire, sinon composer prend 2.20
```

## 9. Ce qui reste à vérifier

- Comportement d'EA 1.17 avec `doctrine-bundle` 2.5 **à l'exécution** (la configuration `doctrine.yaml` des apps peut demander des ajustements — clés dépréciées en 2.x). Rien n'a encore été installé ni exécuté.
- Impact de `persistence` 2 sur `stof/doctrine-extensions-bundle` v1.7.2 : contraintes compatibles, exécution non vérifiée.
- `pagerfanta` 2.7.3 entraîne un retour de `symfony/deprecation-contracts` v3.7.1 → v2.5.4 (branche correspondant à Symfony 4.4).
- Le fork est sur la branche `1.1.x` avec `branch-alias dev-master → 1.1.x-dev` : un tag `1.17.26` est nécessaire pour que les apps puissent le requérir en `^1.17`.
