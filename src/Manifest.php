<?php

namespace Wazobia\NexusMcp;

/**
 * Service manifest — aligned with nexus-mcp-contract manifest.schema.json.
 *
 * Serialized to JSON at GET /mcp/manifest (handler fields stripped).
 *
 * The optional catalog fields (does_not_own, emits, consumes,
 * graphql_queries, graphql_mutations, known_gaps, auth_planes,
 * dependencies, rest_endpoints) carry the additional context the Nexus
 * frontend renders alongside the service description. They are all
 * optional so the SDK remains backwards-compatible with services that
 * haven't yet been upgraded to emit them.
 *
 * The serialization order matches mercury's manifest contract so the
 * Nexus aggregator can render catalogs uniformly.
 */
class Manifest
{
    /** Optional catalog keys, in the canonical order. */
    public const CATALOG_KEYS = [
        'does_not_own',
        'emits',
        'consumes',
        'graphql_queries',
        'graphql_mutations',
        'known_gaps',
        'auth_planes',
        'dependencies',
        'rest_endpoints',
    ];

    /**
     * @param string                   $name            Service name e.g. "muse"
     * @param string                   $namespace       Lowercase namespace e.g. "muse" (used to prefix tool names)
     * @param string                   $version         SemVer string e.g. "1.0.0"
     * @param string                   $description     Short service description
     * @param ManifestContext          $context         DDD context metadata
     * @param McpToolDefinition[]      $tools           Tool definitions (handlers excluded from output)
     * @param string[]                 $does_not_own    Optional — list of concerns this service explicitly does not own
     * @param string[]                 $emits           Optional — list of Kafka topics / events this service publishes
     * @param string[]                 $consumes        Optional — list of Kafka topics / events this service subscribes to
     * @param string[]                 $graphql_queries Optional — names of GraphQL queries this service exposes
     * @param string[]                 $graphql_mutations Optional — names of GraphQL mutations this service exposes
     * @param string[]                 $known_gaps      Optional — list of known defects, gaps, or TODOs documented for operators
     * @param string[]                 $auth_planes     Optional — canonical auth plane identifiers
     *                                                  (e.g. "user-jwt", "service-token", "project-token", "hmac")
     * @param string[]                 $dependencies    Optional — names of upstream services this service depends on
     * @param array<int, array<string, mixed>> $rest_endpoints Optional — array of {method, path, auth, description, ...}
     */
    public function __construct(
        public readonly string $name,
        public readonly string $namespace,
        public readonly string $version,
        public readonly string $description,
        public readonly ManifestContext $context,
        public readonly array $tools = [],
        public readonly array $does_not_own = [],
        public readonly array $emits = [],
        public readonly array $consumes = [],
        public readonly array $graphql_queries = [],
        public readonly array $graphql_mutations = [],
        public readonly array $known_gaps = [],
        public readonly array $auth_planes = [],
        public readonly array $dependencies = [],
        public readonly array $rest_endpoints = [],
    ) {}

    /**
     * Serialize to manifest-safe array (tool handlers excluded).
     *
     * Field order is the canonical contract:
     *   name, namespace, version, description, context,
     *   does_not_own, emits, consumes,
     *   graphql_queries, graphql_mutations,
     *   known_gaps, auth_planes, dependencies, rest_endpoints,
     *   tools
     */
    public function toArray(): array
    {
        $out = [
            'name'        => $this->name,
            'namespace'   => $this->namespace,
            'version'     => $this->version,
            'description' => $this->description,
            'context'     => $this->context->toArray(),
        ];

        // Catalog fields — only emit non-empty ones to keep the wire
        // payload tight. The Nexus aggregator treats missing == empty.
        foreach (self::CATALOG_KEYS as $key) {
            $value = $this->{$key};
            if ($value !== []) {
                $out[$key] = $value;
            }
        }

        $out['tools'] = array_map(
            fn (McpToolDefinition $t) => $t->toManifestArray(),
            $this->tools,
        );

        return $out;
    }
}
