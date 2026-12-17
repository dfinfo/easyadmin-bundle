# Bascule d'une app sur le fork EasyAdmin 1 et Doctrine ORM 2.9

Procédure pour faire passer une app CAUE'PILOTE de `easycorp/easyadmin-bundle` v1.17.25 au fork
`dfinfo/easyadmin-bundle` avec la pile Doctrine ORM 2.9.6, et les pièges qu'elle déclenche.

## Pourquoi

- `doctrine/orm` 2.7.5, bloqué par `doctrine/doctrine-bundle ~1.2` qu'exigeait EA 1.17.25, déclare `php ^7.1` :
  le lock ne se résolvait sous PHP 8.3 qu'avec `--ignore-platform-req=php`, qui masque toute vraie
  incompatibilité. La pile cible se résout **sans** ce drapeau.
- `ExceptionListener.php` d'EA 1.17.25 contient des ternaires imbriqués sans parenthèses, **fatals en PHP 8** :
  une app sur easycorp ne tourne en 8.3 que grâce à un vendor patché à la main. Le fork les corrige.
- Le correctif `EasyAdminTwigExtension` (`$value && method_exists(...)`) devient un paquet versionné au lieu
  d'une retouche de `vendor/` écrasée à chaque `composer install`.

## Le fork

`dfinfo/easyadmin-bundle` (github.com/dfinfo/easyadmin-bundle, branche `1.1.x`, tags `1.17.26` à `1.17.29`) =
EA 1.17.25 (dernière version publiée, février 2021) + patchs df-info :

- `doctrine/doctrine-bundle ^1.2 || ^2.0`, `Doctrine\Common\Persistence\*` → `Doctrine\Persistence\*` ;
- ternaires parenthésés et dépréciations PHP 8 silencées ; `php ^7.2 || ^8.0` (lint 7.4 et 8.3 propres) ;
- `replace: {"easycorp/easyadmin-bundle": "1.17.25"}` : `easyadmin-extensions-bundle`, qui requiert
  `easycorp/easyadmin-bundle ^v1.17`, est satisfait sans modification ;
- `conflict: {"symfony/http-kernel": ">=5.0"}` conservé (voir le chantier Symfony 5 :
  mémoire `project_migration_ea`).

Le fork change le **paquet Composer, pas le namespace PHP** : `EasyCorp\Bundle\EasyAdminBundle\` (et l'alias
`JavierEguiluz\…` en legacy) reste. `bundles.php`, les imports d'`EasyAdminEvents`, `@EasyAdmin/…` et la config
`easy_admin:` des apps et bundles ne changent pas. Retour arrière : remettre `easycorp/easyadmin-bundle` et le lock
précédent.

## Pile cible (variante conservatrice)

| Paquet | Avant | Cible |
|---|---|---|
| `doctrine/orm` | 2.7.5 | **2.9.6** (`"2.9.*"`) |
| `doctrine/common` | 2.13.3 | 3.5.0 (`"^3.0.3"`) |
| `doctrine/persistence` | 1.3.8 | 2.5.7 |
| `doctrine/doctrine-bundle` | 1.12.13 | 2.5.7 |
| `doctrine/doctrine-cache-bundle` | 1.4.0 | **supprimé** |
| `doctrine/collections`, `doctrine/dbal` 2.13.9, `gedmo/doctrine-extensions` 3.2, `symfony/*` 4.4 | — | **inchangés** |
| `pagerfanta/pagerfanta` | 2.x | 2.7.3 |

`orm 2.9.*` et non `^2.7` (qui résoudrait 2.20) : gedmo 3.2 déclare `conflict doctrine/orm >=2.10`, et
`collections` 2.x (types de retour stricts sur ~160 fichiers) comme gedmo 3.13 (comportements de persistance)
élargiraient la recette sans rien apporter à l'objectif. Cette pile tient en plateforme 7.4 comme 8.3 : une app en
`config.platform: 7.4` bascule sans changer de PHP — ne pas mélanger les deux chantiers.

## Séquence par app

Les étapes 1 et 2 précèdent impérativement le premier `composer update`.

0. **Scan des API Doctrine supprimées** sur `src/` de l'app **et** sur les bundles qu'elle installe — les
   corrections sont rétro-compatibles et peuvent partir avant la bascule :
   ```bash
   # type-hints devenus non injectables : remplacer par Doctrine\Persistence\ManagerRegistry
   grep -rn --include=*.php 'Symfony\\Bridge\\Doctrine\\RegistryInterface' <chemins>
   # méthodes retirées de DoctrineBundle\Registry : corriger en getManager() les appels sur un ManagerRegistry
   grep -rnE --include=*.php '\->(getEntityManager|getEntityManagers|getEntityManagerForClass|getEntityManagerNames|getDefaultEntityManagerName|resetEntityManager|getEntityNamespace)\(' <chemins>
   grep -rn --include=*.php 'Doctrine\\Common\\Persistence\\' <chemins>
   ```
   Les `getEntityManager()` sur `EntityRepository` (`$this->`), `QueryBuilder` (`$qb->`) ou `*EventArgs`
   (`$args->`) existent toujours en ORM 2.9 : faux positifs. Un vrai appel sur un `ManagerRegistry` passe en 1.x
   (alias déprécié) et devient un **500 en prod** sur l'app basculée seulement.
1. `git mv config/routes/easy_admin.yaml config/routes/zz_easy_admin.yaml` — sinon la recipe Flex le supprime au
   retrait d'easycorp et la route `easyadmin` passe de `/admin/` à `/admin/base/` (contrôleur métier par défaut).
   Le préfixe `zz_` garde le chargement après `99_dfinfo_cauepilote_base.yaml`.
2. `config/bundles.php` : retirer `DoctrineCacheBundle` (sinon fatal au boot) ; la ligne EasyAdmin en namespace
   `EasyCorp`, **avant** `DfinfoEasyAdminExtensionsBundle`.
3. `composer.json` : `dfinfo/easyadmin-bundle ^1.17` au lieu d'`easycorp/easyadmin-bundle`, dépôt
   `{"type": "vcs", "url": "https://github.com/dfinfo/easyadmin-bundle.git", "no-api": true}`,
   `doctrine/common ^3.0.3`, `doctrine/orm 2.9.*`.
4. `composer_dev.json` : mêmes cibles, fork en dépôt `path`. **Aligner les deux composer clé par clé**, `require`,
   `config.platform` **et** `autoload-dev` compris. Écarts fréquents :
   - `doctrine/doctrine-bundle ^1.1`, `orm 2.7.5` / `common 2.13.3` épinglés : le dev résout doctrine-bundle 1.x
     contre 2.5.7 en prod (autowiring `ManagerRegistry` en échec) ;
   - dépôt `path` du fork absent ;
   - `phpdocumentor/reflection-docblock ^5.4.1` : au-delà de 5.4.1 il exige `doctrine/deprecations ^1.0`,
     incompatible avec l'ORM 2.9.6 → `^5.2` ;
   - `pagerfanta` non contraint (2.0.1 en dev contre 2.7.3 en prod) → `^2.7.3` ;
   - `autoload-dev` incomplet (mapping des tests de bundle absent) : PHPUnit ne démarre plus après le re-dump ;
   - `require.php ^7.4` avec `config.platform: 8.3` : résolution impossible ;
   - `name` hérité (`dfinfo/cauepilote-caue54`) : sans effet, à corriger au passage ;
   - paquet requis en dev seulement : peut faire apparaître dans `bundles.php` une ligne qui tue la prod.
5. Updates :
   - **prod**, sur le host : `composer update --no-install --no-scripts` (écrit le lock seul ; le conteneur n'a
     ni credentials GitHub ni clé SSH pour les dépôts VCS privés) ;
   - **dev**, par `devops/scripts/dcomp.sh` (le `composer_dev.lock` appartient à root).
   `--no-scripts` ne protège **pas** de Flex, qui est un plugin Composer : seul `--no-install` l'empêche de
   tourner. C'est donc l'update dev qui réécrit `bundles.php` et pose les artefacts.
6. **Contrôler `config/bundles.php` par un diff du fichier entier** (`git diff config/bundles.php`), pas en
   cherchant les lignes attendues : seul le retrait de `DoctrineCacheBundle` doit rester. Flex peut avoir
   - ré-ajouté EasyAdmin **en fin de fichier** : ordre inversé avec `DfinfoEasyAdminExtensionsBundle`
     (`ArgumentCountError` sur tous les `new` / `edit`) ou doublon `JavierEguiluz\…\EasyAdminBundle`
     (*Trying to register two bundles with the same name*, fatal au boot) ;
   - ajouté une ligne pour un paquet absent de la prod (*Class … not found* au `cache:clear` de prod).
7. Nettoyer les artefacts de recipes : `config/packages/test/doctrine.yaml` (recipe doctrine-bundle ≥ 2.3,
   `dbname: main_test…` : **détourne la base de test**), `compose.yaml`, `compose.override.yaml`,
   `src/{Controller,Entity}/.gitignore` ; `/symfony_dev.lock` au `.gitignore`. Si l'app requiert encore des
   metapackages (`api-platform/api-pack`, `symfony/serializer-pack`, `symfony/twig-pack`), Flex les dépaquette
   après un update réussi en laissant des requires **sans borne haute** (`api-platform/doctrine-orm: *`,
   `api-platform/symfony: *`, `symfony/orm-pack: *`) : c'est l'update **suivant** qui échoue. Les retirer, garder
   `api-platform/core` contraint.
8. `assets:install` en relatif (dev) — `public/bundles/easyadmin` pointait vers `vendor/easycorp/…`, supprimé :
   `easyadmin-all.min.js` en 404, plus de jQuery, tous les scripts de page tombent et un formulaire dont un script
   réactive des champs `disabled` à l'envoi part sans eux (500). **Invisible aux recettes HTML** (crawler,
   KernelBrowser). En prod, c'est le `composer install` du déploiement qui recopie les assets.
9. `cache:clear` dans le conteneur, route `easyadmin` → `/admin/`, recette depuis le menu réel.

## Recette

- **Listes ET actions `new` / `edit` sur enregistrements réels** : les listes n'instancient pas le form type et ne
  révèlent pas l'inversion d'ordre de `bundles.php`.
- Points où EA touche Doctrine : pagination, recherche, formulaires d'association, autocomplétion.
- Pièges de recette, pas de bascule : un lien `action=edit` **sans `id`** depuis une liste vide rend un 500 ; la
  recherche EA rend `no-results` si la requête omet `sortField` / `sortDirection` ; `conges_demande_*_indiv` en
  500 sous un compte sans fiche annuaire.
- PHPUnit iso avant / après.

## Après la bascule : `bundles.php` reste exposé à chaque `composer update`

Le renommage `zz_` protège le fichier de routes définitivement ; rien ne protège `bundles.php`. Tout
`composer update` ultérieur de l'app, même sans rapport avec EasyAdmin, peut ré-ajouter la ligne
`JavierEguiluz\…\EasyAdminBundle` (recipe auto-générée du fork) et mettre l'app à terre. Contrôler le diff de
`bundles.php` après chaque update ; en prod, jamais de `composer update` (mémoire
`project_composer_update_prod_flex`).

## Vérifier l'état d'une app

Ne jamais déduire « basculée » ou « déployée » d'une note : lire le `vendor/composer/installed.json` de l'app en
prod — `dfinfo/easyadmin-bundle` présent, `easycorp/easyadmin-bundle` absent, `doctrine/orm` 2.9.6.
