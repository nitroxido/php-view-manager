# php-view-manager

A PHP 8.4 template engine that compiles `.view.php` templates into PHP classes. It provides automatic HTML escaping, ICU MessageFormat i18n, fragment caching, layout inheritance, and components. Adapters are available for Laravel and Symfony.

## Requirements

- PHP 8.4+
- `ext-intl` (ICU MessageFormat)
- `ext-json` (catalog serialization)
- `ext-mbstring` (UTF-8 string handling)

## Installation

### Standalone

```bash
composer require phpviewmanager/core
```

### Laravel

```bash
composer require phpviewmanager/adapter-laravel
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag=php-view-manager-config
```

### Symfony

```bash
composer require phpviewmanager/adapter-symfony
```

Register the bundle in `config/bundles.php`:

```php
return [
    PhpViewManager\Symfony\PhpViewManagerBundle::class => ['all' => true],
];
```

---

## Quick Start (Standalone)

```php
use PhpViewManager\Core\ViewConfig;
use PhpViewManager\Core\ViewEngine;

$engine = ViewEngine::create(new ViewConfig(
    templatePath: '/app/resources/views',
    compiledPath: '/app/storage/views/compiled',
));

echo $engine->render('pages.home', ['title' => 'Hello']);
```

Template files use the `.view.php` extension by default. The dot-notation name `pages.home` maps to `resources/views/pages/home.view.php`.

---

## Template Syntax

### Output

```blade
{{-- This is a comment. It is not emitted. --}}

{{ $variable }}                {{-- HTML-escaped output --}}
{{ $variable | upper | trim }} {{-- Filtered output (plugins) --}}
{!! $trustedHtml !!}           {{-- Raw, unescaped output --}}
```

All `{{ }}` output is HTML-escaped by default using `htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE` and UTF-8 encoding.

### Layout Inheritance

Define a layout (`layouts/app.view.php`):

```blade
<!DOCTYPE html>
<html>
<head><title>{{ $title }}</title></head>
<body>
@yield('content')
@yield('scripts', '')
</body>
</html>
```

Use the layout in a child template:

```blade
@extends('layouts.app')

@section('content')
    <h1>{{ $title }}</h1>
@endsection

@section('scripts')
    <script src="/app.js"></script>
@endsection
```

### Includes

```blade
@include('partials.header')
@include('partials.alert', ['message' => $error])
```

### Components

Define a component (`components/card.view.php`):

```blade
@props(['title' => 'Default Title', 'class' => ''])

<div class="card {{ $class }}">
    <h2>{{ $title }}</h2>
    <div class="card-body">
        @yield('default')
    </div>
    @if($this->sections->has('footer'))
    <div class="card-footer">
        @yield('footer')
    </div>
    @endif
</div>
```

Use the component:

```blade
@component('components.card', ['title' => 'My Card', 'class' => 'featured'])
    <p>Card content goes here.</p>
    @slot('footer')
        <a href="#">Read more</a>
    @endslot
@endcomponent
```

### Control Structures

```blade
@if($user->isAdmin())
    <a href="/admin">Admin</a>
@elseif($user->isMod())
    <a href="/mod">Moderation</a>
@else
    <a href="/dashboard">Dashboard</a>
@endif

@foreach($items as $item)
    <li>{{ $loop->iteration }}. {{ $item->name }}</li>
@endforeach

@for($i = 0; $i < 10; $i++)
    {{ $i }}
@endfor

@while($queue->count() > 0)
    {{ $queue->shift() }}
@endwhile
```

The `$loop` variable is available inside `@foreach`:

| Property | Type | Description |
|---|---|---|
| `$loop->index` | int | Zero-based index |
| `$loop->iteration` | int | One-based iteration count |
| `$loop->count` | int | Total number of items |
| `$loop->first` | bool | True on the first iteration |
| `$loop->last` | bool | True on the last iteration |
| `$loop->remaining()` | int | Items remaining after current |
| `$loop->even()` | bool | True when index is even |
| `$loop->odd()` | bool | True when index is odd |
| `$loop->depth` | int | Nesting depth (1 = outermost) |
| `$loop->parent` | ?LoopMeta | Enclosing loop, or null |

### Fragment Caching

```blade
@cache('sidebar', ttl: 3600, tags: ['nav'])
    {{-- Expensive sidebar markup --}}
@endcache
```

Cache entries are keyed by the first argument, support a TTL in seconds, and can be invalidated by tag. The cache driver is configured in `ViewConfig`.

### Error Boundaries

```blade
@try
    @include('widgets.live-feed')
@catch
    <p>Feed unavailable.</p>
@endtry
```

### i18n Skip

Wrap content that must not be extracted for translation:

```blade
@skip
    <code>printf("Hello, %s", $name);</code>
@endskip
```

---

## i18n

### Configuration

Enable i18n in `ViewConfig`:

```php
new ViewConfig(
    templatePath:    '/app/resources/views',
    compiledPath:    '/app/storage/views/compiled',
    i18nEnabled:     true,
    defaultLocale:   'en',
    i18nCatalogPath: '/app/resources/lang/vm',
    i18nNamespace:   'app',
)
```

### Catalog Files

Catalogs are JSON files placed in `i18nCatalogPath`, one per locale:

```
resources/lang/vm/
    en.json
    fr.json
    es.json
```

Catalog format:

```json
{
  "locale": "en",
  "messages": {
    "app.greeting": "Hello, {name}!",
    "app.items_count": "{count, plural, one {# item} other {# items}}",
    "app.welcome_back": "Welcome back, {name}."
  }
}
```

Messages use ICU MessageFormat syntax (`ext-intl` required for plurals and select patterns).

### Locale Fallback

The engine resolves locales in priority order. For locale `fr-CA`:

1. `fr-CA`
2. `fr`
3. `en` (configured default)

Custom chains can be registered on `LocaleFallbackChain::setOverride()`.

### Auto-Extraction

During compilation, static text nodes are automatically extracted as translation keys when `i18nEnabled` is true. The extracted keys are merged into the default locale catalog. Wrap content with `@skip` / `@endskip` to suppress extraction for a block.

Per-template namespace and context overrides:

```blade
@namespace('checkout')
@context('form')
```

---

## Caching

Three cache drivers are available:

| Driver | Config value | Notes |
|---|---|---|
| In-memory | `array` | Default. Cleared on each request. |
| Filesystem | `filesystem` | Persistent. Requires `cachePath`. |
| None | `null` | Disables fragment caching. |

Configure in `ViewConfig`:

```php
new ViewConfig(
    // ...
    cacheDriver: 'filesystem',
    cachePath:   '/app/storage/views/cache',
)
```

The filesystem cache stores entries as JSON, indexes them by tag, and supports TTL expiry. Entries are invalidated by calling `CacheProvider::flush(['tag1', 'tag2'])`.

---

## Output Escaping

`ViewEngine::escape()` supports multiple contexts:

| Context | Function | Use for |
|---|---|---|
| `html` (default) | `htmlspecialchars` with `ENT_QUOTES` | HTML body content |
| `attr` | Same as `html` | HTML attribute values |
| `js` | `json_encode` with `JSON_HEX_*` flags | Inline JavaScript values |
| `url` | `rawurlencode` | URL path or query components |
| `css` | Hex-encodes non-alphanumeric chars | CSS property values |
| `raw` | No escaping | Pre-sanitized HTML only |

Specify the context in a template:

```blade
<a href="{{ $url | url }}">Link</a>
<script>var name = {{ $name | js }};</script>
```

Register a custom context via `Escaper::register(string $context, callable $fn)`.

---

## Plugins (Filters and Functions)

Register filters before creating the engine:

```php
$plugins = new PluginRegistry();
$plugins->registerFilter('upper', fn(mixed $v) => strtoupper((string)$v));
$plugins->registerFilter('truncate', fn(mixed $v, int $len = 100) => mb_substr((string)$v, 0, $len));

$engine = new ViewEngine($config, plugins: $plugins);
```

Use in templates:

```blade
{{ $title | upper }}
{{ $body | truncate:200 }}
```

---

## Laravel Integration

After installing and publishing the config file (`config/php-view-manager.php`):

```php
// config/php-view-manager.php
return [
    'template_path'      => resource_path('views'),
    'compiled_path'      => storage_path('framework/views/compiled'),
    'namespace'          => 'Generated',
    'template_extension' => '.view.php',

    'i18n' => [
        'enabled'      => true,
        'catalog_path' => resource_path('lang/vm'),
        'namespace'    => 'app',
    ],

    'cache' => [
        'driver' => 'filesystem',
        'path'   => storage_path('framework/views/cache'),
    ],
];
```

Resolve the engine from the container:

```php
use PhpViewManager\Core\ViewEngine;

$html = app(ViewEngine::class)->render('pages.home', ['title' => 'Hello']);
```

### Artisan Commands

```bash
php artisan view:compile          # Compile stale templates
php artisan view:compile --force  # Recompile all templates
php artisan view:check-i18n       # Validate i18n catalogs
```

---

## Symfony Integration

After installing and registering the bundle, configure in `config/packages/php_view_manager.yaml` (or via the bundle's extension):

```yaml
php_view_manager:
    template_path:      '%kernel.project_dir%/templates'
    compiled_path:      '%kernel.cache_dir%/view_manager'
    template_extension: '.view.php'
    i18n:
        enabled:      true
        catalog_path: '%kernel.project_dir%/translations/vm'
        namespace:    'app'
    cache:
        driver: 'filesystem'
        path:   '%kernel.cache_dir%/view_manager/cache'
```

Inject `ViewEngine` using autowiring:

```php
use PhpViewManager\Core\ViewEngine;

class HomeController extends AbstractController
{
    public function index(ViewEngine $engine): Response
    {
        return new Response($engine->render('pages.home', ['title' => 'Hello']));
    }
}
```

### Console Commands

```bash
php bin/console view:compile      # Compile stale templates
php bin/console view:check-i18n   # Validate i18n catalogs
```

---

## ViewConfig Reference

| Parameter | Type | Default | Description |
|---|---|---|---|
| `templatePath` | string | — | Root directory for `.view.php` source files |
| `compiledPath` | string | — | Directory for compiled PHP class files |
| `mode` | string | `development` | `development` (compile on demand) or `production` (pre-compiled only) |
| `generatedNamespace` | string | `Generated` | Root PHP namespace for generated classes |
| `i18nEnabled` | bool | `true` | Enable i18n extraction and translation lookup |
| `defaultLocale` | string | `en` | Default locale tag |
| `i18nCatalogPath` | string | `''` | Directory holding locale JSON catalog files |
| `i18nNamespace` | string | `''` | Default catalog namespace for auto-extracted keys |
| `cacheDriver` | string | `array` | `filesystem`, `array`, or `null` |
| `cachePath` | string | `''` | Root directory for filesystem cache entries |
| `lockPath` | string | `''` | Directory for compiler lock files (concurrent bootstrap safety) |
| `templateExtension` | string | `.view.php` | Template file extension |

In `production` mode the engine does not compile on demand. Run `bootstrap()` (or the framework CLI command) before deploying.

---

## Pre-compiling at Bootstrap

Call `bootstrap()` once at application startup to compile all stale templates:

```php
$result = $engine->bootstrap();

if (!$result->success) {
    foreach ($result->errors as $template => $message) {
        error_log("Compile error in {$template}: {$message}");
    }
}

echo "Compiled {$result->compiled} templates in {$result->duration}s";
```

Concurrent calls to `bootstrap()` are safe: each template is protected by a file-based lock.

---

## Security

- **Output escaping**: All `{{ }}` expressions are HTML-escaped by default. Use `{!! !!}` only for content you have already sanitized.
- **Path traversal**: Template names (dot-notation) are validated to reject `..` sequences at the parser level and at the engine entry point.
- **Readonly AST**: Compiled class files are derived from developer-authored templates, not from end-user input.
- **Final classes**: All compiler and runtime classes are `final` and cannot be subclassed to override security-relevant behavior.
- **Strict types**: All code uses `declare(strict_types=1)`.
- **No `eval`**: The compiler generates PHP source files written to disk; there is no `eval` call at any stage.

For reporting vulnerabilities, see [SECURITY.md](SECURITY.md).

---

## Testing

```bash
composer install
vendor/bin/phpunit
```

The test suite covers the lexer, parser, i18n extraction, locale fallback, context stack, output escaping, and bootstrap compilation.

---

## License

MIT
