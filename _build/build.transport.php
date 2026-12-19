<?php
/**
 * Build an installable MODX 3 transport package for SimpleSearch Plus.
 *
 * Usage:
 *   php _build/build.transport.php --modx-root=/path/to/modx
 *   MODX_ROOT=/path/to/modx php _build/build.transport.php
 *
 * The resulting archive is written to _packages/ in this repository.
 */

use MODX\Revolution\modCategory;
use MODX\Revolution\modChunk;
use MODX\Revolution\modSnippet;
use MODX\Revolution\modSystemSetting;
use MODX\Revolution\Transport\modPackageBuilder;
use MODX\Revolution\modX;
use xPDO\Transport\xPDOTransport;

const SIMPLESEARCH_NAME = 'SimpleSearchPlus';
const SIMPLESEARCH_NAMESPACE = 'simplesearchplus';
const SIMPLESEARCH_LEGACY_NAMESPACE = 'simplesearch';
const SIMPLESEARCH_VERSION = '1.0.0-beta';
const SIMPLESEARCH_RELEASE = 'pl';

/** Print a useful error and stop the build. */
function buildFail(string $message, int $status = 1): void
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit($status);
}

/**
 * Return a small PSR-4 autoloader when Composer has not generated one yet.
 * SimpleSearch currently has no third-party runtime dependencies.
 */
function ensureComponentAutoloader(string $componentPath): void
{
    $autoloadFile = $componentPath . 'vendor/autoload.php';
    if (is_file($autoloadFile)) {
        return;
    }

    $vendorPath = dirname($autoloadFile);
    if (!is_dir($vendorPath) && !mkdir($vendorPath, 0775, true) && !is_dir($vendorPath)) {
        buildFail("Cannot create the component vendor directory: {$vendorPath}");
    }

    $autoload = <<<'PHP'
<?php
spl_autoload_register(static function ($class) {
    $prefix = 'SimpleSearch' . chr(92);
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $path = dirname(__DIR__) . '/src/' . str_replace(chr(92), '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});
PHP;

    if (file_put_contents($autoloadFile, $autoload . "\n") === false) {
        buildFail("Cannot write the component autoloader: {$autoloadFile}");
    }
}

/**
 * Parse a YAML scalar used in _build/gpm.yaml. The parser below intentionally
 * supports only the scalar quoting used by this project's own property file.
 */
function simpleYamlScalar(string $value): string
{
    $value = trim($value);
    if (strlen($value) >= 2) {
        $quote = $value[0];
        if (($quote === "'" || $quote === '"') && $value[strlen($value) - 1] === $quote) {
            $value = substr($value, 1, -1);
            if ($quote === "'") {
                $value = str_replace("''", "'", $value);
            } else {
                $value = stripcslashes($value);
            }
        }
    }
    return $value;
}

/**
 * Read the property definitions for a named snippet from the simple GPM YAML
 * structure in _build/gpm.yaml. No YAML library is required on the build host.
 */
function readSnippetProperties(string $yamlFile, string $snippetName): array
{
    $lines = file($yamlFile, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        buildFail("Cannot read package metadata: {$yamlFile}");
    }

    $insideSnippets = false;
    $insideSnippet = false;
    $insideProperties = false;
    $currentProperty = null;
    $currentOption = null;
    $properties = [];

    foreach ($lines as $line) {
        if (preg_match('/^snippets:\s*$/', $line)) {
            $insideSnippets = true;
            continue;
        }
        if ($insideSnippets && preg_match('/^[^\s#][^:]*:\s*.*$/', $line)) {
            break;
        }
        if (!$insideSnippets) {
            continue;
        }

        if (preg_match('/^  - name:\s*(.+?)\s*$/', $line, $match)) {
            if ($insideSnippet) {
                break;
            }
            $insideSnippet = simpleYamlScalar($match[1]) === $snippetName;
            continue;
        }
        if (!$insideSnippet) {
            continue;
        }

        if (preg_match('/^    properties:\s*$/', $line)) {
            $insideProperties = true;
            continue;
        }
        if (!$insideProperties) {
            continue;
        }

        if (preg_match('/^      - name:\s*(.+?)\s*$/', $line, $match)) {
            if ($currentProperty !== null) {
                $properties[$currentProperty['name']] = $currentProperty;
            }
            $currentProperty = [
                'name' => simpleYamlScalar($match[1]),
                'desc' => '',
                'type' => 'textfield',
                'options' => [],
                'value' => '',
                'lexicon' => '',
            ];
            $currentOption = null;
            continue;
        }
        if ($currentProperty === null) {
            continue;
        }

        if (preg_match('/^          - text:\s*(.*)\s*$/', $line, $match)) {
            $currentProperty['options'][] = ['text' => simpleYamlScalar($match[1]), 'value' => ''];
            $currentOption = count($currentProperty['options']) - 1;
            continue;
        }
        if (preg_match('/^            value:\s*(.*)\s*$/', $line, $match) && $currentOption !== null) {
            $currentProperty['options'][$currentOption]['value'] = simpleYamlScalar($match[1]);
            continue;
        }
        if (preg_match('/^        ([A-Za-z][A-Za-z0-9_]*):(?:\s+(.*))?\s*$/', $line, $match)) {
            $key = $match[1];
            $value = isset($match[2]) ? simpleYamlScalar($match[2]) : '';
            if (in_array($key, ['description', 'type', 'value', 'lexicon'], true)) {
                $targetKey = $key === 'description' ? 'desc' : $key;
                $currentProperty[$targetKey] = $value;
            }
        }
    }

    if ($currentProperty !== null) {
        $properties[$currentProperty['name']] = $currentProperty;
    }

    return $properties;
}

/** Convert a source directory to the payload expected by xPDOFileVehicle. */
function addFileVehicle(modPackageBuilder $builder, string $source, string $target, string $name): void
{
    $vehicle = $builder->createVehicle(
        [
            'source' => $source,
            'target' => $target,
            'name' => $name,
        ],
        [
            'vehicle_class' => 'xPDO\\Transport\\xPDOFileVehicle',
        ]
    );

    if (!$builder->putVehicle($vehicle)) {
        buildFail("Could not add file vehicle for {$source}");
    }
}

@set_time_limit(0);
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '1');

$repoRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR;
$componentPath = $repoRoot . 'core/components/simplesearch/';
$assetsPath = $repoRoot . 'assets/components/simplesearch/';
$gpmFile = $repoRoot . '_build/gpm.yaml';
foreach ([$componentPath . 'bootstrap.php', $assetsPath . 'connector.php', $gpmFile] as $requiredFile) {
    if (!is_file($requiredFile)) {
        buildFail("Required project file was not found: {$requiredFile}");
    }
}
ensureComponentAutoloader($componentPath);

$localConfig = __DIR__ . DIRECTORY_SEPARATOR . 'build.config.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

// Find MODX core from an explicit path first, then by walking up from this extra.
$corePath = defined('MODX_CORE_PATH') ? MODX_CORE_PATH : '';
if ($corePath === '') {
    $environmentCore = getenv('MODX_CORE_PATH');
    if ($environmentCore !== false && trim($environmentCore) !== '') {
        $corePath = trim($environmentCore);
    } else {
        $directory = __DIR__;
        do {
            $candidate = $directory . DIRECTORY_SEPARATOR . 'core';
            if (is_file($candidate . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.inc.php')) {
                $corePath = $candidate;
                break;
            }
            $parent = dirname($directory);
            if ($parent === $directory) {
                break;
            }
            $directory = $parent;
        } while (true);
    }
}

if ($corePath === '') {
    buildFail('MODX core not found. Set MODX_CORE_PATH or install this extra under the MODX root.');
}
$corePath = rtrim($corePath, '/\\') . DIRECTORY_SEPARATOR;
if (!is_file($corePath . 'config' . DIRECTORY_SEPARATOR . 'config.inc.php')) {
    buildFail("MODX_CORE_PATH does not contain config/config.inc.php: {$corePath}");
}
if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', $corePath);
}

$coreAutoload = MODX_CORE_PATH . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($coreAutoload)) {
    require_once $coreAutoload;
}
$bootstrap = MODX_CORE_PATH . 'model' . DIRECTORY_SEPARATOR . 'modx' . DIRECTORY_SEPARATOR . 'modx.class.php';
if (is_file($bootstrap)) {
    require_once $bootstrap;
}
if (!class_exists(modX::class)) {
    buildFail("MODX bootstrap not found or could not be loaded from: {$bootstrap}");
}

/** @var modX $modx */
$modx = new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget('ECHO');
if (!class_exists(modPackageBuilder::class)) {
    $modx->loadClass('transport.modPackageBuilder', '', false, true);
}
if (!class_exists(modPackageBuilder::class)) {
    buildFail('Could not load MODX modPackageBuilder from the selected core.');
}

$outputDirectory = $repoRoot . '_packages' . DIRECTORY_SEPARATOR;
if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true) && !is_dir($outputDirectory)) {
    buildFail("Cannot create package output directory: {$outputDirectory}");
}

$builder = new modPackageBuilder($modx);
$builder->directory = $outputDirectory;
$builder->createPackage(SIMPLESEARCH_NAME, SIMPLESEARCH_VERSION, SIMPLESEARCH_RELEASE);
// Keep the original namespace for existing lexicon and settings keys.
if (!$builder->registerNamespace(
    SIMPLESEARCH_LEGACY_NAMESPACE,
    false,
    true,
    '{core_path}components/simplesearch/',
    '{assets_path}components/simplesearch/'
)) {
    buildFail('Could not register the legacy SimpleSearch namespace in the transport package.');
}

// Register the new namespace last so it is the primary namespace for packaged elements.
if (!$builder->registerNamespace(
    SIMPLESEARCH_NAMESPACE,
    false,
    true,
    '{core_path}components/simplesearch/',
    '{assets_path}components/simplesearch/'
)) {
    buildFail('Could not register the SimpleSearchPlus namespace in the transport package.');
}

// Package component files before static elements so their source paths are in place at install time.
addFileVehicle(
    $builder,
    $componentPath,
    "return MODX_CORE_PATH . 'components/';",
    'simplesearch'
);
addFileVehicle(
    $builder,
    $assetsPath,
    "return MODX_ASSETS_PATH . 'components/';",
    'simplesearch'
);

$category = $modx->newObject(modCategory::class);
$category->set('category', 'SimpleSearch');
$category->set('parent', 0);
$category->set('rank', 0);

$chunks = [
    'SearchForm' => 'searchform.chunk.tpl',
    'SearchNoResults' => 'searchnoresults.chunk.tpl',
    'SearchResults' => 'searchresults.chunk.tpl',
    'SearchResult' => 'searchresult.chunk.tpl',
    'PageLink' => 'pagelink.chunk.tpl',
    'CurrentPageLink' => 'currentpagelink.chunk.tpl',
    'SearchResultLi' => 'searchresultli.chunk.tpl',
];
foreach ($chunks as $name => $file) {
    $chunkFile = $componentPath . 'elements/chunks/' . $file;
    $content = file_get_contents($chunkFile);
    if ($content === false) {
        buildFail("Cannot read chunk source: {$chunkFile}");
    }
    $chunk = $modx->newObject(modChunk::class);
    $chunk->fromArray([
        'name' => $name,
        'description' => 'SimpleSearch ' . $name . ' chunk',
        'category' => 0,
        'content' => $content,
        'static' => 1,
        'static_file' => '{core_path}components/simplesearch/elements/chunks/' . $file,
        'properties' => [],
    ], '', true, true);
    $category->addMany($chunk, 'Chunks');
}

$snippets = [
    'SimpleSearch' => [
        'file' => 'SimpleSearch.php',
        'description' => 'Search published MODX resources and, optionally, MiniShop3 product data and options.',
    ],
    'SimpleSearchForm' => [
        'file' => 'SimpleSearchForm.php',
        'description' => 'Render a SimpleSearch form with optional vanilla JavaScript AJAX enhancement.',
    ],
];
foreach ($snippets as $name => $definition) {
    $snippetFile = $componentPath . 'elements/snippets/' . $definition['file'];
    $content = file_get_contents($snippetFile);
    if ($content === false) {
        buildFail("Cannot read snippet source: {$snippetFile}");
    }
    $snippet = $modx->newObject(modSnippet::class);
    $snippet->fromArray([
        'name' => $name,
        'description' => $definition['description'],
        'category' => 0,
        'snippet' => $content,
        'static' => 1,
        'static_file' => '{core_path}components/simplesearch/elements/snippets/' . $definition['file'],
        'properties' => readSnippetProperties($gpmFile, $name),
    ], '', true, true);
    $category->addMany($snippet, 'Snippets');
}

$categoryAttributes = [
    xPDOTransport::UNIQUE_KEY => 'category',
    xPDOTransport::PRESERVE_KEYS => false,
    xPDOTransport::UPDATE_OBJECT => true,
    xPDOTransport::RESOLVE_FILES => true,
    xPDOTransport::RESOLVE_PHP => true,
];
$categoryVehicle = $builder->createVehicle($category, $categoryAttributes);
if (!$builder->putVehicle($categoryVehicle)) {
    buildFail('Could not add the SimpleSearch category and its elements to the transport package.');
}

$settings = [
    [
        'key' => 'simplesearchplus.driver_class',
        'value' => '',
        'area' => 'Drivers',
        'namespace' => SIMPLESEARCH_NAMESPACE,
    ],
    [
        'key' => 'simplesearchplus.autosuggest_tv',
        'value' => '',
        'area' => 'Autosuggest',
        'namespace' => SIMPLESEARCH_NAMESPACE,
    ],
    [
        'key' => 'simplesearch.driver_class',
        'value' => '',
        'area' => 'Drivers',
        'namespace' => SIMPLESEARCH_LEGACY_NAMESPACE,
    ],
    [
        'key' => 'simplesearch.autosuggest_tv',
        'value' => 'simpleSearchAutoSuggestions',
        'area' => 'Autosuggest',
        'namespace' => SIMPLESEARCH_LEGACY_NAMESPACE,
    ],
];
foreach ($settings as $settingData) {
    $setting = $modx->newObject(modSystemSetting::class);
    $setting->fromArray($settingData + [
        'namespace' => SIMPLESEARCH_LEGACY_NAMESPACE,
        'xtype' => 'textfield',
        'editedon' => 0,
    ], '', true, true);
    $settingVehicle = $builder->createVehicle($setting, [
        xPDOTransport::UNIQUE_KEY => 'key',
        xPDOTransport::PRESERVE_KEYS => false,
        xPDOTransport::UPDATE_OBJECT => true,
    ]);
    if (!$builder->putVehicle($settingVehicle)) {
        buildFail("Could not add system setting {$settingData['key']} to the transport package.");
    }
}

if (!$builder->pack()) {
    buildFail('MODX could not pack the transport archive. Check the MODX logs and _packages/ permissions.');
}

$archive = $outputDirectory . $builder->filename;
echo "Built transport package: {$archive}\n";
