# Portage du fork EasyAdminBundle vers Symfony 5.4 — prototype

**Date** : 26 août 2026
**Branche** : `symfony5-proto` (partie de `1.1.x`)
**Statut** : prototype fonctionnel, **non mergé, non déployé**

---

## 1. Pourquoi

EasyAdmin 1.x bloquait toute montée Symfony, et le blocage était **déclaré**, pas latent.
Le `composer.json` du fork contenait :

```json
"conflict": { "symfony/http-kernel": ">=5.0" }
```

avec toutes les contraintes `symfony/*` plafonnées à `^4.0`. Composer refusait donc la
résolution avant même toute exécution.

L'ancien plan de migration EA (option C) prévoyait de monter Symfony **avant** de remplacer
le moteur EA1 : cet ordre est infaisable. Ce prototype teste l'alternative — porter le fork
lui-même à Symfony 5.4, en gardant le namespace `EasyCorp\Bundle\EasyAdminBundle\` intact
pour que les 32 apps et les 19 bundles métier ne bougent pas.

## 2. Résultat

| Test | Symfony 4.4.51 | Symfony 5.4.45 |
|---|---|---|
| Résolution Composer | ✅ | ✅ |
| Compilation du conteneur / boot du kernel | ✅ | ✅ |
| Vue `list` | ✅ HTTP 200 | ✅ HTTP 200 |
| Vue `new` | ✅ HTTP 200 | ✅ HTTP 200 |
| Vue `edit` | ✅ HTTP 200 | ✅ HTTP 200 |
| Vue `show` | ✅ HTTP 200 | ✅ HTTP 200 |
| Vue `search` | ✅ HTTP 200 | ✅ HTTP 200 |
| **POST `new`** → 302 + ligne créée en base | ✅ | ✅ |
| **POST `edit`** → 302 + valeurs relues en base | ✅ | ✅ |
| Lint PHP 7.4 sur 110 fichiers | ✅ 0 erreur | ✅ 0 erreur |
| Lint PHP 8.3 sur 110 fichiers | ✅ 0 erreur | ✅ 0 erreur |

**La non-régression Symfony 4.4 est le point clé** : le même code passe les deux suites, donc
les 29 apps non basculées ne sont pas impactées par un merge.

Résolution obtenue en 5.4 : `symfony 5.4.45`, `doctrine/orm 2.9.6`, `dbal 2.13.9`,
`collections 1.8.0`, `persistence 2.5.7`, `doctrine-bundle 2.5.7` — exactement la cible
conservatrice retenue pour le chantier fork/Doctrine.

## 3. Ce qui a été corrigé

17 fichiers, +171 / −93.

### 3.1 `composer.json`

- **Suppression du bloc `conflict`** — le blocage lui-même.
- Contraintes `symfony/*` : `~2.3|~3.0|^4.0` → `^4.4 || ^5.0`.
- Ajout des composants requis par le code et jusque-là implicites : `symfony/error-handler`,
  `symfony/cache`, `symfony/options-resolver`, `symfony/yaml`, `symfony/var-dumper`.
- `twig/twig` : `~1.42|~2.11` → `^2.12 || ^3.0`.
- **`twig/extensions` retiré** — paquet abandonné **et inutilisé** (le bundle a son propre
  filtre `easyadmin_truncate`).
- **`doctrine/cache` retiré** — voir § 3.4.
- `psr/log` élargi à `^1.0 || ^2.0 || ^3.0`, `doctrine/doctrine-bundle` à `^1.12 || ^2.0`.

### 3.2 `AdminController` — le vrai morceau

`Symfony\Bundle\FrameworkBundle\Controller\Controller` est **retiré en Symfony 5.0**.

- `extends Controller` → `extends AbstractController`.
- `AbstractController` est un `ServiceSubscriber` : son `get()` ne résout plus que les
  services déclarés dans `getSubscribedServices()`. Cette méthode a été **ajoutée**, couvrant
  les 6 identifiants historiquement récupérés via `$this->get()` dans ce contrôleur.
- `dispatch($eventName, $event)` → **`dispatch($event, $eventName)`** : l'ordre des arguments
  d'`EventDispatcherInterface::dispatch()` a été inversé en Symfony 4.3 et l'ancien est
  supprimé en 5.0. C'est un piège silencieux : le code se lit pareil et part en erreur de type.

### 3.3 Enregistrement des services (`services.xml`)

Deux ajouts, tous deux imposés par le passage à `AbstractController` :

1. **`AdminController` déclaré comme service** (`public`, `autowire`, `autoconfigure`).
   Sans lui, le `ControllerResolver` lève
   `"AdminController" has no container set, did you forget to define it as a service subscriber?`.
2. **Alias classe → id** pour `ConfigManager`, `Autocomplete`, `Paginator`, `QueryBuilder`.
   Le service locator résout **par type** ; sans ces alias, `getSubscribedServices()` ne peut
   rattacher les services et `$this->get('easyadmin.config.manager')` échoue avec
   `"even though it exists in the app's container, the container inside … is a smaller service locator"`.

### 3.4 `CacheManager` réécrit

`Doctrine\Common\Cache\FilesystemCache` est retiré en `doctrine/cache` 2.0, et le paquet est
abandonné. La classe est réécrite sur `Symfony\Component\Cache\Adapter\FilesystemAdapter`.

**L'API publique est inchangée** (`getItem`, `hasItem`, `save`) : elle accepte et renvoie
directement des valeurs, pas des `CacheItem`. `getItem()` renvoie toujours `false` sur absence,
comme le faisait `Doctrine\Common\Cache::fetch()`. Seul consommateur : `ConfigManager`.

### 3.5 Événements HttpKernel renommés

| Avant | Après |
|---|---|
| `FilterControllerEvent` | `ControllerEvent` |
| `GetResponseForExceptionEvent` | `ExceptionEvent` |
| `$event->getException()` | `$event->getThrowable()` |

### 3.6 Signatures durcies en Symfony 5

- `EasyAdminDataCollector::collect(…, \Exception $e = null)` → **`\Throwable`**
  (`DataCollectorInterface`).
- `EasyAdminExtension::getExtendedTypes()` → **`: iterable`** (`FormTypeExtensionInterface`).

### 3.7 `Symfony\Component\Debug` supprimé

Le composant Debug est retiré en Symfony 5.0. `Exception\FlattenException` bascule sur
`Symfony\Component\ErrorHandler\Exception\FlattenException` (src + legacy).

> À noter : `FlattenException::create()` est déprécié au profit de `createFromThrowable()`.
> Fonctionnel en 5.4, à traiter avant une montée en Symfony 6.

### 3.8 Twig

- Alias `\Twig_*` → classes namespacées (`Twig\Environment`, `Twig\Extension\AbstractExtension`,
  `Twig\TwigFunction`, `Twig\TwigFilter`, `Twig\Loader\FilesystemLoader`). Compatible Twig 2 **et** 3.
- **Filtre `transchoice` retiré en Symfony 5** — 6 occurrences dans 4 templates, remplacées par
  `|trans({'%count%': …}, 'EasyAdminBundle')`.

> Les templates utilisaient déjà `{% apply spaceless %}` : aucune correction nécessaire de ce côté.

## 4. Ce qui reste à faire avant un merge

| # | Point | Volume |
|---|---|---|
| 1 | **Enregistrer les 8 contrôleurs de bundles métier comme services** (tag `controller.service_arguments`) — voir § 5 | 7 blocs YAML |
| 2 | Recette navigateur réelle sur une app pilote en Symfony 5.4 (`/crawler-caue`) | — |
| 3 | Exécution des tests sous PHP 8.3 (impossible sur le poste, voir § 6) | — |
| 4 | Vérifier `easyadmin-extensions` et `grid`/`matrix`/`multifilter` sous Symfony 5.4 | non couvert ici |
| 5 | Décider du sort de `legacy/` (namespace `JavierEguiluz`, déprécié depuis 1.16) | — |

## 5. Impact sur les 25 contrôleurs qui héritent d'`AdminController`

| Origine | Nombre | Action nécessaire |
|---|---|---|
| **Apps** (`CAUE*/app/src/Controller/`) | 17 | **Aucune** — déjà couverts par `App\Controller\` + tag `controller.service_arguments` dans `config/services.yaml` |
| **Bundles métier** | 8 | **À enregistrer** : base (2), cc (1), cdoc (1), conv (1), cp (1), perm (1), sensib (1) |

Aucun des 8 n'utilise `$this->get()` : il ne s'agit que de les déclarer comme services, pas de
réécrire leur code. `cdoc` a déjà un `services.yaml` avec le tag ; les 6 autres bundles ont leur
config dans `src/Resources/config/services/services.yaml`.

## 6. Limite de la validation

Les tests d'exécution ont tourné **sous PHP 7.4** (host). Le PHP 8.3 du poste n'a ni `ext-dom`
ni `ext-xml`, ce qui empêche Symfony de lire les `services.xml` — c'est une limite de la machine
de dev, pas du fork. Sur 8.3, seul le **lint** a pu être passé (110 fichiers, 0 erreur).
La validation d'exécution en 8.3 doit se faire sur prod2 ou dans le container docker.

Par ailleurs le prototype porte sur une entité de test à 3 champs. Il **ne couvre pas** les
champs riches réellement utilisés dans CAUE'PILOTE (associations, Vich, autocomplete, onglets,
multifilter) ni les surcharges de `easyadmin-extensions`.

## 7. Comment rejouer le prototype

```bash
cd /home/denis/df-info/src/EasyAdminBundle
git checkout symfony5-proto
```

Environnements de test générés dans le scratchpad de session :
`ea-sf5-test/` (Symfony 5.4) et `ea-sf44-test/` (Symfony 4.4), chacun avec :

- `boot.php` — compile le conteneur et liste les services easyadmin
- `setup_db.php` — schéma SQLite + 3 produits
- `request.php` — GET sur les 5 vues, contrôle du code HTTP
- `write_test.php` — POST `new` et `edit`, relecture en base

Les deux pointent le fork en `repositories: [{type: path, options: {symlink: true}}]`, donc
toute modification du fork est prise en compte après un simple `rm -rf var/cache`.

---

*Prototype réalisé le 26/08/2026. Analyse amont :
`df-info/cauepilote/devops/documentation/etat-des-lieux-modeles-claude-et-config-20260826.md`.*
