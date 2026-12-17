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

| Étape | Contenu | Portée | Statut |
|---|---|---|---|
| 1 | Fork : `replace` + `doctrine-bundle ^1.2 \|\| ^2.0` + les 2 fichiers `Persistence` | fork seul | **fait** |
| 2 | Tag `dfinfo/easyadmin-bundle` 1.17.26, poussé | fork seul | **fait** |
| 3 | Renommer le namespace dans les 11 fichiers hors fork | 1 bundle + 7 apps | **fait**, non commité |
| 3 bis | Retrait de weasyprint (`framework-bundle` 0.1.219 + 6 `composer.json` + 5 `bundles.php` + 1 yaml) | 1 bundle + 6 apps | **fait** |
| 4 | Pilote **CAUE32** : bascule fork, `common ^3.0.3`, `orm 2.9.*`, dev aligné | 1 app | **fait**, commité |
| 5 | Recette end-user sur le pilote | 1 app | **fait** — 89/91 en 200 |
| 6 | Généralisation aux 31 autres apps | 31 apps | en cours — **CAUE30 et ATD30 basculées, recettées et déployées en prod2 le 04/09/2026** (crawler : 147 OK et 119 OK, 0 KO) ; **CAUE27 basculée et recettée le 04/09/2026** (première app prod1, commit `9898ced` branche `upgrade`, déploiement en cours) ; **CAUE64 basculée, recettée et déployée en prod2 le 09/09/2026** ; **CAUE31 basculée et recettée le 17/09/2026** (prod1, non déployée) ; reste 23 apps |
| 7 | `pagerfanta` 2.7.3 (indépendant) | toutes | à faire |

### Séquence par app, pour l'étape 6

Ordre impératif — les points 1 et 2 doivent précéder le `composer update` :

0. **Scan des API Doctrine supprimées** sur le `src/` de l'app *et* sur les bundles qu'elle installe (cf. § « Scan préalable » ci-dessous) — à faire avant tout, les corrections sont rétro-compatibles et peuvent être livrées sans attendre la bascule
1. `git mv config/routes/easy_admin.yaml config/routes/zz_easy_admin.yaml` (échappe à la recipe Flex)
2. `config/bundles.php` : retirer `DoctrineCacheBundle` (31 apps concernées) ; vérifier que `EasyAdminBundle` est en namespace `EasyCorp`
3. `composer.json` : `easycorp/easyadmin-bundle` → `dfinfo/easyadmin-bundle ^1.17` + repo VCS https `no-api`, `doctrine/common ^3.0.3`, `doctrine/orm 2.9.*`
4. `composer_dev.json` : mêmes cibles, fork en repo `path` + symlink, `php ^8.3` et `config.platform` pour les apps prod2 — **pour une app prod1, garder `php ^7.4` et `config.platform: 7.4` dans les deux composer** (cf. § 8 ter) ; dans tous les cas, comparer les deux fichiers **clé par clé**, c'est le désalignement le plus coûteux du chantier
5. `composer update --no-install --no-scripts` (prod) puis `COMPOSER=composer_dev.json composer update` (dev, via `devops/scripts/dcomp.sh`). ⚠ **`--no-scripts` ne protège PAS de Flex** : Flex est un *plugin* Composer, pas un script post-install — un update lancé avec ce drapeau déroule quand même les recipes (constaté sur CAUE64, 09/09/2026). Ce qui protège réellement, c'est **`--no-install`** : sans installation, pas de plugin actif. C'est donc l'update **dev** qui touche `bundles.php` et pose les artefacts, l'update prod n'écrivant que le lock.
6. **Contrôler `config/bundles.php` en DIFFANT LE FICHIER ENTIER** (`git diff config/bundles.php`), pas en greppant les lignes attendues : Flex y ajoute une ligne EasyAdmin en fin de fichier (doublon ou ordre inversé selon l'app) → une seule ligne, avant `DfinfoEasyAdminExtensionsBundle` ; **et il peut en ajouter d'autres**, pour tout package requis par `composer_dev.json` mais absent de `composer.json` (cf. CAUE31, § 8 quater)
7. `cache:clear` dans le container, contrôle de la route `easyadmin` (doit rendre `/admin/`), recette end-user depuis le menu réel — **listes ET actions `new`/`edit`** (les listes n'instancient pas le form type, elles ne révèlent pas l'inversion d'ordre)

### Pièges par app, à vérifier avant l'update

| Point | Symptôme si négligé | Apps concernées |
|---|---|---|
| `require.php` en `^7.4` avec `config.platform: 8.3` | résolution impossible : « Root composer.json requires php ^7.4 but your php version (8.3; overridden via config.platform) » | **CAUE11 (corrigé), 17, 38, 87** |
| `composer_dev.json` désaligné de `composer.json` (ex. `doctrine-bundle: ^1.1`) | le dev résout une version différente de la prod (1.6.13 vs 2.5.7) → autowiring `Doctrine\Persistence\ManagerRegistry` en échec | vu sur CAUE11 et **CAUE27** (le plus désaligné : `doctrine-bundle ^1.1`, `orm 2.7.5`, `common 2.13.3` épinglés, `php ^7.2.15`, `name` en `cauepilote-caue54`) — à comparer clé par clé sur chaque app |
| Artefacts posés par les recipes pendant l'update dev | `config/packages/test/doctrine.yaml` (recipe `doctrine-bundle >=2.3`) **détourne la base de test** vers `main_test…` ; `compose.yaml` / `compose.override.yaml` et `src/{Controller,Entity}/.gitignore` polluent le dépôt | vu sur **CAUE27** — nettoyer après l'update, et ajouter `/symfony_dev.lock` au `.gitignore` |
| **Flex dépaquette les metapackages** encore requis par l'app | l'update **réussit** et écrit le lock, puis Flex remplace dans `composer.json` `api-platform/api-pack`, `symfony/serializer-pack`, `symfony/twig-pack` par leurs composants — dont certains **sans borne haute** (`api-platform/doctrine-orm: *`, `api-platform/symfony: *`, `symfony/orm-pack: *`). L'update **suivant** échoue alors sur *api-platform/doctrine-orm … require php >=8.1* | vu sur **CAUE31** (17/09/2026) — ne concerne que les apps qui requièrent encore des packs ; les apps déjà basculées étaient toutes dépaquetées |
| **Une ligne `bundles.php` apparaît pour un package requis en DEV seulement** | le kernel boote en dev mais **pas en prod** : *Class '…' not found* au premier `cache:clear`, `post-install-cmd` en échec code 255, app au sol | vu sur **CAUE31** : `Dfinfo\TbiBundle\DfinfoTbiBundle`, requis par `composer_dev.json` seul et retiré de la prod par la migration tbi 1.6. **Origine de l'écriture non élucidée** (cf. § 8 quater). Contrôler `bundles.php` par un diff complet |
| `autoload-dev` de `composer_dev.json` incomplet | invisible tant que l'autoloader dev n'est pas re-dumpé ; après l'update, PHPUnit ne démarre plus : *Class "…\Tests\Functional\AppWebTestCase" not found* | vu sur **CAUE31** — le mapping des tests de bundle (`Dfinfo\Cauepilote\CongesBundle\Tests\` → `tests/conges-bundle/`) n'existait que dans `composer.json` |

### Scan préalable des API Doctrine supprimées (étape 0)

Ajouté le **2026-08-02**, après deux régressions découvertes en production sur caue11. La bascule monte `doctrine-bundle` 1.12.13 → 2.5.7 : du code jusque-là seulement déprécié devient **fatal**, et le symptôme n'apparaît que sur l'app basculée, une par une, en production.

Deux contrôles, à passer sur `src/` de l'app **et** sur les bundles qu'elle installe :

```bash
# C — type-hints devenus non injectables (le plus large)
grep -rn --include=*.php 'Symfony\\Bridge\\Doctrine\\RegistryInterface' <chemins>

# B — méthodes supprimées de DoctrineBundle\Registry (à qualifier par récepteur)
grep -rnE --include=*.php '\->(getEntityManager|getEntityManagers|getEntityManagerForClass|getEntityManagerNames|getDefaultEntityManagerName|resetEntityManager|getEntityNamespace)\(' <chemins>
```

**Rubrique C** — `Registry` n'implémente plus `Symfony\Bridge\Doctrine\RegistryInterface` en doctrine-bundle 2.x (l'interface existe toujours, plus aucune classe ne l'implémente) ⇒ tout service type-hinté ainsi devient non injectable. Remplacer par `Doctrine\Persistence\ManagerRegistry`, interface parente satisfaite par **les deux** piles.

**Rubrique B** — ne retenir que les appels portant sur un `ManagerRegistry`. Sur `EntityRepository` (`$this->`), `QueryBuilder` (`$qb->`) et `LifecycleEventArgs` (`$args->`), `getEntityManager()` existe toujours en ORM 2.9.6 : ce sont des faux positifs. Corriger les vrais en `getManager()`.

Les deux corrections sont **rétro-compatibles** (`getManager()` et `ManagerRegistry` existent aussi en doctrine-bundle 1.x) : elles se livrent aux 32 apps sans attendre leur bascule.

Audit complet du parc au 2026-08-02 — méthode, diff d'API vérifié vendor contre vendor, et les 11 fichiers corrigés : `df-info/cauepilote/claude-documentation/audit_apis_doctrine_supprimees_fork_20260802.md`, script réutilisable `scan_doctrine.sh` à côté. Le parc est propre à cette date ; le scan reste à repasser sur le bundle `dashboard` (sources absentes du checkout local) et sur tout code ajouté depuis.

À l'issue de l'étape 6, plus aucun package ne déclare de contrainte excluant PHP 8.3 et `composer install` tourne sans `--ignore-platform-req=php`.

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

## 8 bis. Pilote CAUE32 — exécuté le 2026-07-27

Fork taggé **1.17.26** et poussé ; `framework-bundle` **0.1.219** (retrait weasyprint) ; `composer.json` **et** `composer_dev.json` de CAUE32 alignés (fork en repo `path` + symlink côté dev, VCS https + `no-api` côté prod).

Lock de prod résolu **sans `--ignore-platform-req`** : 165 → 160 packages, **aucun package hors contrat PHP 8.3**.

Recette end-user (`/run-caue`, dev docker PHP 8.3), en partant du **menu réel** — 91 entités :

| Résultat | Nb | Détail |
|---|---|---|
| HTTP 200 | **89** | listes EA de 11 domaines (base, cc, sensib, cp, grh, conges, calendar, cotis, tps, convention, budget) |
| HTTP 403 | 1 | `conges_personnel_has_compteur_init` — action `list` en `disabled_actions`, comportement voulu |
| HTTP 500 | 1 | `conges_demande_conges_indiv` sous `dev@df-info.com` (pas de fiche annuaire) — **faux positif connu** ; rend « Mes demandes de congés » sous `f.poulle@caue32.fr` |

Rendu visuel vérifié (screenshot) : liste, menu, pagination (1-15 sur 1081), actions et profil corrects.

Contrôles complémentaires : `cache:clear` OK en PHP 8.3 ; `doctrine:schema:validate` remonte des erreurs de mapping **préexistantes** (CAUE11, toujours en ORM 2.7.5, remonte exactement les mêmes).

### Deux points découverts, structurants pour la généralisation

1. **`DoctrineCacheBundle` dans `config/bundles.php`** — présent dans **31 apps** du périmètre (toutes sauf CAUE32, corrigée). Le package disparaît avec `doctrine-bundle` 2.x : la ligne doit être retirée **dans le même mouvement**, sinon boot fatal.
2. **Symfony Flex supprime `config/routes/easy_admin.yaml`** — piège majeur. En retirant `easycorp/easyadmin-bundle` du lock, le `composer update` déclenche l'« unconfigure » de sa recipe, qui supprime ce fichier et la ligne correspondante de `bundles.php` (même mécanisme pour `doctrine-cache-bundle`). Or ce fichier importe `@EasyAdminBundle/Controller/AdminController.php` avec `prefix: /admin`, et comme il est chargé après `99_dfinfo_cauepilote_base.yaml`, sa définition de la route nommée `easyadmin` l'emporte. Sans lui :

   | | Route `easyadmin` | Contrôleur |
   |---|---|---|
   | avec le fichier | `/admin/` | `EasyCorp\…\AdminController::indexAction` |
   | sans le fichier | **`/admin/base/`** | `Base\Controller\EasyAdmin\OrganismeHasContactController::indexAction` |

   L'URL du backend change et le contrôleur par défaut devient un contrôleur métier. L'app continue de fonctionner (les liens du menu sont générés), mais tout favori ou lien externe vers `/admin/?entity=…` tombe en 404.

   **Flex touche aussi `config/bundles.php`** (confirmé sur CAUE11, 2026-07-27). Le fork déclarant `replace: easycorp/easyadmin-bundle`, Flex enchaîne `unconfigure` (retrait de la ligne) puis `configure` (ré-ajout **en fin de fichier**, sous le nom de classe porté par la recipe). Résultat selon l'app :

   | App | Effet observé |
   |---|---|
   | CAUE32 | ligne `EasyCorp\…` déplacée en fin → **inversion de l'ordre** avec `DfinfoEasyAdminExtensionsBundle` → `ArgumentCountError` sur toutes les actions `new`/`edit` |
   | CAUE11 | ligne `JavierEguiluz\…` **ajoutée en doublon** → `Trying to register two bundles with the same name "EasyAdminBundle"` |

   ⇒ **Après chaque `composer update` de bascule, contrôler `config/bundles.php` : une seule ligne EasyAdmin, et positionnée AVANT `DfinfoEasyAdminExtensionsBundle`.** L'ordre compte : les extensions DI sont chargées dans cet ordre et la dernière définition de service l'emporte.

   **Parade appliquée : renommer le fichier en `config/routes/zz_easy_admin.yaml`, AVANT la bascule.** `Flex\Configurator\AbstractConfigurator::removeFiles()` supprime par chemin exact (`file_exists()` puis `unlink()`), sans motif ni contrôle de contenu — sous un autre nom, le fichier est invisible pour la recipe. Le préfixe `zz_` préserve l'ordre de chargement, qui doit rester postérieur à `99_dfinfo_cauepilote_base.yaml`.

   Vérifié : une fois le package absent du lock, un nouveau `composer update` ne resupprime pas le
   **fichier de routes** (l'unconfigure ne se déclenche qu'au retrait), et le renommage préalable en
   `zz_` annule ce risque-là de toute façon.

   ⚠ **Correction du 04/09/2026 — `config/bundles.php`, lui, reste exposé à CHAQUE `composer update`
   ultérieur.** La formulation précédente (« le risque ne porte que sur le premier update de chaque
   app ») était fausse pour ce fichier. Constaté sur CAUE30 : `bundles.php` a été contrôlé et trouvé
   propre juste après l'update de bascule, puis c'est un update **ultérieur et sans aucun rapport**
   (ajout de `twig/string-extra` au `composer_dev.json`) qui a réintroduit la ligne
   `JavierEguiluz\…\EasyAdminBundle` en fin de fichier ⇒ *Trying to register two bundles with the
   same name "EasyAdminBundle"*, toute l'app en 500 — y compris des écrans qu'on croyait valider.

   Conséquence pratique : **contrôler `bundles.php` après chaque `composer update` de l'app**, pas
   seulement après celui de la bascule, et se méfier d'une recette passée entre deux updates. Le
   symptôme est franc (fatal au boot), mais il se déclenche à un moment où l'on ne surveille plus ce
   fichier. Aucune parade équivalente au `zz_` n'existe ici : la recipe vise la classe du bundle, pas
   un chemin.

3. **CAUE32 chargeait `JavierEguiluz\Bundle\EasyAdminBundle\EasyAdminBundle`** (namespace déprécié depuis EA 1.16), seule des 32 apps. Corrigé en `EasyCorp\...`. Le fork fournit les deux (`class_alias` en fin de `src/EasyAdminBundle.php`), donc c'était fonctionnel mais divergent. Aucun autre usage du namespace legacy dans le code des apps et bundles.

### Rappel sur le nommage du fork

Le fork change le **package Composer** (`easycorp/easyadmin-bundle` → `dfinfo/easyadmin-bundle`), **pas le namespace PHP** (`EasyCorp\Bundle\EasyAdminBundle\` inchangé). C'est ce qui rend la bascule transparente : `bundles.php`, les imports d'`EasyAdminEvents`, l'alias Twig `@EasyAdmin/…` et la config `easy_admin:` restent identiques. Vérifié au runtime : la classe résout vers `df-info/src/EasyAdminBundle/src/EasyAdminBundle.php`, et `vendor/easycorp/` n'existe plus.

## 8 ter. CAUE27 — première app **prod1 / PHP 7.4** (2026-09-04)

Toutes les apps basculées jusqu'ici visaient PHP 8.3 (prod2), ce qui laissait ouverte la question du
parc prod1 — 19 apps. CAUE27 la tranche : **la cible du § 2 tient telle quelle sur PHP 7.4**, sans la
moindre adaptation. `php` reste `^7.4` et `config.platform` `7.4` dans les **deux** composer, l'ORM
2.9.6 déclarant `php ^7.1 || ^8.0` et doctrine-bundle 2.5.7 `php ^7.1 || ^8.0`. Résolution passée
**sans `--ignore-platform-req`**, comme sur prod2.

⚠ **Ne pas confondre avec le passage à PHP 8**, qui relève du chantier `/migrate-app-prod1-prod2`.
Monter `require.php` à `^8.3` sur une app encore servie en 7.4 la casserait. La ligne « `require.php`
en `^7.4` avec `config.platform: 8.3` » du tableau des pièges ne vise que les apps **déjà migrées
vers prod2** dont le `require` n'avait pas suivi (CAUE17, CAUE87) — pas les apps prod1.

Côté outillage, rien à adapter : `devops/scripts/dcomp.sh` résout déjà sous PHP 7.4
(`prooph/composer:7.4`).

### Quel update expose `config/bundles.php` — précision

L'update **prod** (`composer update --no-install --no-scripts`) n'a rien touché : il n'écrit que le
lock, Flex ne tourne pas. C'est l'update **dev**, via `dcomp.sh` qui ne passe pas `--no-scripts`, qui
a exécuté les 42 recipes et réintroduit `JavierEguiluz\Bundle\EasyAdminBundle\EasyAdminBundle::class`
en fin de `bundles.php` ⇒ `cache:clear` en échec sur *Trying to register two bundles with the same
name "EasyAdminBundle"*. Cas CAUE11 à l'identique.

Le point 6 de la séquence garde donc tout son sens, mais on sait maintenant **après lequel des deux
updates** il se joue.

### Artefacts de recipes — un qui n'est pas cosmétique

Les 42 recipes ont laissé `compose.yaml`, `compose.override.yaml`, `src/Controller/.gitignore`,
`src/Entity/.gitignore`, `symfony_dev.lock` — et surtout :

```yaml
# config/packages/test/doctrine.yaml, posé par la recipe doctrine/doctrine-bundle >=2.3
doctrine:
    dbal:
        dbname: 'main_test%env(default::TEST_TOKEN)%'
```

Il **détourne la base de test** de l'app vers une base `main_test` inexistante. Le supprimer fait
partie de la bascule, pas du ménage. `symfony_dev.lock` va au `.gitignore` (comme sur CAUE30).

### `composer_dev.json` — le plus désaligné du parc à ce jour

`name` encore en `dfinfo/cauepilote-caue54` (essaimage), `php ^7.2.15` (l'ancien conteneur
`nanoninja/php-fpm:7.2.15`), **`doctrine/doctrine-bundle ^1.1`** — exactement le cas CAUE11, le dev
aurait résolu 1.12.13 contre 2.5.7 en prod — plus `orm 2.7.5` et `common 2.13.3` **épinglés**, et
`symfony/translation 4.4.30`, `twig-bundle ^4.4`, `twig/extra-bundle ^2.12` en retrait de
`composer.json`. Tout réaligné.

Un seul écart laissé volontairement : `sendinblue/api-v3-sdk`, présent en dev seul alors que l'app
tourne en `contact_api_provider: mailchimp`. Le retirer suppose de vérifier
`services/sendinblue.yaml` du base-bundle — hors périmètre d'une bascule.

`pagerfanta` était **déjà en v2.7.3 des deux côtés** : rien à épingler, contrairement à CAUE38.

### Scan étape 0 et recette

Scan sur l'app + ses **13 bundles installés** : 0 occurrence de `Doctrine\Common\Persistence\`, 0
`RegistryInterface` Doctrine. Les 10 appels à `getEntityManager()` sont **tous** des faux positifs
qualifiés par receveur — `EntityRepository` (`$this->`), `QueryBuilder` (`$qb->`),
`LifecycleEventArgs` (`$args->`) — où la méthode existe toujours en ORM 2.9.6.

Recette depuis le **menu réel**, 74 entités :

| | 200 | 403 | 500 |
|---|---|---|---|
| listes | **73** | 1 — `conges_personnel_has_compteur_init`, `list` en `disabled_actions` | 0 |
| actions `new` | **69** | 5 (permissions) | **0** |
| actions `edit`, sur enregistrements réels suivis depuis les listes | **66** | 0 | **0** |

Les 8 entités sans `edit` n'exposent pas de lien dans leur liste. Points de recette prioritaires du
§ 7 vérifiés : pagination (`cc_projet`, « 16 - 30 sur 428 »), recherche (`action=search`, résultats
non vides sur cc et annuaire), autocomplétion (`action=autocomplete` → JSON d'organismes). Route
`easyadmin` → `/admin/` (le renommage `zz_` a joué). Suite PHPUnit : **106 tests, 195 assertions, 0
échec**.

Commit `9898ced` sur la branche `upgrade` de CAUE27.

## 8 quater. CAUE31 — prod1 (2026-09-17)

Deuxième app prod1 après CAUE27, même profil : `php ^7.4` et `config.platform: 7.4` conservés dans
les deux composer. Lock de prod résolu **sans `--ignore-platform-req`** : 156 packages, aucun hors
contrat PHP 8.3.

Scan étape 0 **propre** sur l'app et ses 14 bundles installés : 0 `Doctrine\Common\Persistence\`,
0 `RegistryInterface` Doctrine (les 2 hits sont des `FormRegistryInterface` Symfony), et les 8
`getEntityManager()` tous faux positifs qualifiés par receveur — `EntityRepository`, `QueryBuilder`,
`OnFlushEventArgs`.

### Deux pièges nouveaux

**1. Flex dépaquette les metapackages, après un update réussi.** C'est le point à retenir de cette
app. L'update a résolu et écrit le lock correctement, puis Flex a remplacé dans `composer.json`
`api-platform/api-pack ^1.2` par `api-platform/core`, `api-platform/doctrine-orm: *`,
`api-platform/symfony: *`, `nelmio/cors-bundle`, `phpstan/phpdoc-parser` et `symfony/orm-pack: *`,
`symfony/serializer-pack` par `property-access` / `property-info` / `serializer`, et
`symfony/twig-pack` par `twig-bundle`. Trois de ces requires arrivent **sans borne haute** :
`api-platform/doctrine-orm: *` résout en v4, qui exige PHP >= 8.2, et l'update **suivant** échoue.

Le symptôme est déroutant parce qu'il ne se manifeste pas sur le run fautif : le lock produit est
bon, c'est le `composer.json` laissé derrière qui ne résout plus.

Correctif : retirer les trois requires non bornés et `phpstan/phpdoc-parser`, garder
`api-platform/core` contraint. On retombe exactement sur la forme des apps déjà basculées
(CAUE11/27/32/64), qui portent toutes `api-platform/core`, `nelmio/cors-bundle`,
`symfony/{property-access,property-info,serializer,twig-bundle}` et **aucune** des trois autres.
Le dépaquetage lui-même se conserve : il ne se rejoue pas, il n'y a plus de pack dans le require.

**2. `autoload-dev` désaligné entre les deux composer.** `composer_dev.json` n'avait pas le mapping
`Dfinfo\Cauepilote\CongesBundle\Tests\` → `tests/conges-bundle/` que porte `composer.json`.
Sans effet tant que l'autoloader dev n'est pas régénéré ; l'update dev le re-dumpe depuis
`composer_dev.json`, et PHPUnit ne démarre plus du tout (*Class "…\AppWebTestCase" not found*).
À ajouter au « comparer clé par clé » du point 4 : l'alignement porte aussi sur `autoload-dev`.

### Ce qui s'est passé comme prévu

`bundles.php` : doublon `JavierEguiluz\…\EasyAdminBundle` réintroduit en fin de fichier par
l'update dev, cas CAUE11/CAUE27 à l'identique. Artefacts de recipes : `config/packages/test/doctrine.yaml`
(base de test détournée), `src/{Controller,Entity}/.gitignore`, `symfony_dev.lock` — supprimés,
`/symfony_dev.lock` ajouté au `.gitignore`. `config/packages/prod/deprecations.yaml` et
`config/preload.php` conservés : les apps déjà basculées les ont aussi. Le renommage `zz_` a tenu,
la route `easyadmin` rend `/admin/`.

### Recette

Depuis le menu réel, 87 entités :

| | 200 | 403 | 500 |
|---|---|---|---|
| listes | **83** | 1 — `conges_personnel_has_compteur_init`, `list` en `disabled_actions` | 3 — `conges_demande_*_indiv` sous `dev@df-info.com` (pas de fiche annuaire), **200 sous un vrai collaborateur** |
| actions `new` | **82** | 5 (permissions) | **0** |
| actions `edit`, sur enregistrements réels | **75** | 4 | **0** |

Les 8 entités sans `edit` testable sont 4 listes vides et 4 écrans « Mes … » sans lien d'édition.
⚠ Piège de recette : suivre un lien `action=edit` **sans `id`** depuis une liste vide rend un 500
(« Impossible to access an attribute "id" on a null variable ») qui n'a rien d'une régression —
n'extraire que les liens portant un `id=`.

Points prioritaires du § 7 vérifiés : pagination (`base_annuaire_organisme`, 1-15 sur 1791),
recherche (la requête EA exige `sortField` et `sortDirection`, sinon elle rend `no-results` à tort),
autocomplétion (JSON d'organismes). PHPUnit : **143 tests, 284 assertions**, bilan strictement
identique à celui d'avant la bascule, aux mêmes 13 tests rouges préexistants (données GRH
manquantes, et un test `SessionBuilder` du bundle conges qui suppose une stratégie d'init que
l'app n'utilise pas).

### Le déploiement a échoué au premier essai — Flex, encore, et sur un autre package

`composer install` en prod a rendu `Class 'Dfinfo\TbiBundle\DfinfoTbiBundle' not found` (`src/Kernel.php:23`), `cache:clear` en code 255, `post-install-cmd` en échec : **app au sol**.

Le fichier portait une ligne `Dfinfo\TbiBundle\DfinfoTbiBundle::class` en fin de `bundles.php`. Ce package est requis par `composer_dev.json` **et pas par `composer.json`** — en prod il n'est pas installé, la migration tbi 1.6 l'ayant retiré. Le contrôle du point 6 avait bien été passé, mais **en greppant les lignes attendues** (`EasyAdmin`, `DoctrineCache`, `JavierEguiluz`) : le doublon documenté a été vu et retiré, cette seconde ligne non.

**L'origine de l'écriture n'est pas établie.** Ce qui l'est : la ligne était absente au début de la session (elle n'est ni dans le commit précédent ni dans le parent du commit de bascule), et elle est présente dans ce dernier. L'hypothèse Flex, spontanée, **ne résiste pas à la vérification** : `BundlesConfigurator::configure()` exige une recipe portant une clé `bundles`, or `dfinfo/tbi-bundle` n'a pas de recipe publique, l'app ne déclare aucun endpoint de recipes privé, `extra.symfony.allow-contrib` est à `false`, et Flex 1.22 n'a aucun enregistrement automatique pour les packages de type `symfony-bundle`. Flex a bien réécrit `bundles.php` pendant l'update dev — la ligne `JavierEguiluz`, elle, vient d'une recipe publique — mais rien ne montre qu'il soit l'auteur de celle-ci.

Leçon : le contrôle de `bundles.php` se fait par un **diff du fichier entier**. Et le vrai facteur de risque n'est pas EasyAdmin en particulier, c'est **tout écart de require entre les deux composer** — un package en dev seul suffit à faire écrire une ligne mortelle en prod.

Correctif : ligne retirée, le diff de `bundles.php` depuis avant la bascule se réduit alors au seul retrait voulu de `DoctrineCacheBundle`. Le `vendor/` de prod était déjà correct, seul le fichier devait remonter.

⚠ **Reste à déployer.** Non commité à ce jour. À trancher avant : `composer.lock` **n'est pas suivi
par git** sur cette app, alors que le déploiement s'appuie sur un lock versionné.

## 9. Ce qui reste à vérifier

- Comportement d'EA 1.17 avec `doctrine-bundle` 2.5 **à l'exécution** (la configuration `doctrine.yaml` des apps peut demander des ajustements — clés dépréciées en 2.x). Rien n'a encore été installé ni exécuté.
- Impact de `persistence` 2 sur `stof/doctrine-extensions-bundle` v1.7.2 : contraintes compatibles, exécution non vérifiée.
- `pagerfanta` 2.7.3 entraîne un retour de `symfony/deprecation-contracts` v3.7.1 → v2.5.4 (branche correspondant à Symfony 4.4).
- Le fork est sur la branche `1.1.x` avec `branch-alias dev-master → 1.1.x-dev` : un tag `1.17.26` est nécessaire pour que les apps puissent le requérir en `^1.17`.
