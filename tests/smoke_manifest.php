<?php
/**
 * Standalone smoke test for the Manifest catalog-field changes.
 *
 * Runs without composer/phpunit installed — uses plain PHP assertions.
 * Run with:
 *   php tests/smoke_manifest.php
 */

declare(strict_types=1);

require __DIR__ . '/../src/Manifest.php';
require __DIR__ . '/../src/ManifestContext.php';
require __DIR__ . '/../src/McpToolDefinition.php';

use Wazobia\NexusMcp\Manifest;
use Wazobia\NexusMcp\ManifestContext;
use Wazobia\NexusMcp\McpToolDefinition;

$pass = 0;
$fail = 0;
$testNo = 0;

function assertTrue(bool $cond, string $msg): void {
    global $pass, $fail, $testNo;
    $testNo++;
    if ($cond) {
        $pass++;
        echo "  ✅  test{$testNo}: {$msg}\n";
    } else {
        $fail++;
        echo "  ❌  test{$testNo}: {$msg}\n";
    }
}

function _manifest(array $catalog = []): Manifest {
    $tools = [
        new McpToolDefinition(
            name: 'muse__health_check',
            description: 'Lightweight liveness check that returns the current status of the listener.',
            inputSchema: ['type' => 'object', 'properties' => [], 'required' => []],
            annotations: null,
            handler: null,
        ),
    ];

    return new Manifest(
        name: 'muse',
        namespace: 'muse',
        version: '1.0.0',
        description: 'Muse is the blog service.',
        context: new ManifestContext(
            domain: 'Blog',
            purpose: 'Posts.',
            boundedContext: 'Owns posts.',
            keyEntities: ['Post'],
            aggregates: ['Post'],
        ),
        tools: $tools,
        does_not_own: $catalog['does_not_own'] ?? [],
        emits: $catalog['emits'] ?? [],
        consumes: $catalog['consumes'] ?? [],
        graphql_queries: $catalog['graphql_queries'] ?? [],
        graphql_mutations: $catalog['graphql_mutations'] ?? [],
        known_gaps: $catalog['known_gaps'] ?? [],
        auth_planes: $catalog['auth_planes'] ?? [],
        dependencies: $catalog['dependencies'] ?? [],
        rest_endpoints: $catalog['rest_endpoints'] ?? [],
    );
}

echo "Manifest catalog-field smoke tests\n";
echo "==================================\n";

// 1. Accepts catalog fields without breaking.
$m = _manifest([
    'does_not_own' => ['user auth (Mercury)'],
    'emits' => ['platform.audit.events'],
    'auth_planes' => ['user-jwt', 'hmac'],
    'graphql_queries' => ['author', 'post'],
    'graphql_mutations' => ['createPost'],
]);
$dump = $m->toArray();
assertTrue($dump['does_not_own'] === ['user auth (Mercury)'], 'does_not_own passes through');
assertTrue($dump['emits'] === ['platform.audit.events'], 'emits passes through');
assertTrue($dump['auth_planes'] === ['user-jwt', 'hmac'], 'auth_planes passes through');
assertTrue($dump['graphql_queries'] === ['author', 'post'], 'graphql_queries passes through');
assertTrue($dump['graphql_mutations'] === ['createPost'], 'graphql_mutations passes through');

// 2. Drops empty catalog fields from the wire payload.
$m = _manifest();
$dump = $m->toArray();
assertTrue(! isset($dump['does_not_own']), 'empty does_not_own dropped');
assertTrue(! isset($dump['emits']), 'empty emits dropped');
assertTrue(! isset($dump['consumes']), 'empty consumes dropped');
assertTrue(! isset($dump['graphql_queries']), 'empty graphql_queries dropped');
assertTrue(! isset($dump['graphql_mutations']), 'empty graphql_mutations dropped');
assertTrue(! isset($dump['known_gaps']), 'empty known_gaps dropped');
assertTrue(! isset($dump['auth_planes']), 'empty auth_planes dropped');
assertTrue(! isset($dump['dependencies']), 'empty dependencies dropped');
assertTrue(! isset($dump['rest_endpoints']), 'empty rest_endpoints dropped');

// 3. Canonical key order matches mercury's contract.
$m = _manifest([
    'does_not_own' => ['x'],
    'emits' => ['topic.a'],
    'consumes' => ['topic.consumer'],
    'graphql_queries' => ['q1'],
    'graphql_mutations' => ['m1'],
    'known_gaps' => ['g1'],
    'auth_planes' => ['hmac'],
    'dependencies' => ['mercury'],
    'rest_endpoints' => [['method' => 'GET', 'path' => '/x', 'auth' => 'none']],
]);
$dump = $m->toArray();
$keys = array_keys($dump);

$expectedPrefix = [
    'name', 'namespace', 'version', 'description', 'context',
    'does_not_own', 'emits', 'consumes',
    'graphql_queries', 'graphql_mutations',
    'known_gaps', 'auth_planes', 'dependencies', 'rest_endpoints',
];
assertTrue(array_slice($keys, 0, count($expectedPrefix)) === $expectedPrefix, 'canonical key order');
assertTrue(end($keys) === 'tools', 'tools is last');

// 4. tools array serialises without handlers.
assertTrue($dump['tools'][0]['name'] === 'muse__health_check', 'tool name in dump');
assertTrue(! array_key_exists('handler', $dump['tools'][0]), 'handler stripped from tool dump');

// 5. rest_endpoints array of objects.
assertTrue($dump['rest_endpoints'][0]['method'] === 'GET', 'rest_endpoints shape preserved');
assertTrue($dump['rest_endpoints'][0]['path'] === '/x', 'rest_endpoints path preserved');

// 6. CATALOG_KEYS constant matches manifest contract.
assertTrue(Manifest::CATALOG_KEYS[0] === 'does_not_own', 'CATALOG_KEYS[0]');
$catalogKeys = Manifest::CATALOG_KEYS;
assertTrue(end($catalogKeys) === 'rest_endpoints', 'CATALOG_KEYS last');

// 7. Backwards compatibility — old call sites still work without catalog args.
$m = new Manifest(
    name: 'muse',
    namespace: 'muse',
    version: '1.0.0',
    description: 'Muse',
    context: new ManifestContext(
        domain: 'Blog',
        purpose: 'Posts.',
        boundedContext: 'Posts.',
        keyEntities: [],
        aggregates: [],
    ),
);
$dump = $m->toArray();
assertTrue($dump['name'] === 'muse', 'BC: name preserved');
assertTrue($dump['tools'] === [], 'BC: empty tools array');
assertTrue(! isset($dump['does_not_own']), 'BC: no catalog fields when not passed');

echo "\nResults: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
