<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

use PhpViewManager\Compiler\Ast\ComponentNode;
use PhpViewManager\Compiler\Ast\IncludeNode;
use PhpViewManager\Compiler\Ast\Node;
use PhpViewManager\Compiler\Ast\TemplateNode;
use PhpViewManager\Core\Exceptions\CircularDependencyException;

/**
 * Builds a directed acyclic graph of template dependencies and
 * returns a topologically sorted compilation order.
 *
 * A template depends on:
 *   – its @extends parent (layout)
 *   – every @include('path')
 *   – every @component('name')
 */
final class DependencyGraph
{
    /** @var array<string, string[]> Maps template name to its direct dependency names. */
    private array $edges = [];

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /** Register the direct dependencies of a single template. */
    public function add(string $template, TemplateNode $ast): void
    {
        $deps = [];

        if ($ast->layout !== null) {
            $deps[] = $ast->layout->name;
        }

        $this->collectDeps($ast->body, $deps);

        $this->edges[$template] = array_unique($deps);
    }

    /**
     * Return all registered templates in a safe compilation order
     * (dependencies before dependents).
     *
     * @return string[]
     * @throws CircularDependencyException
     */
    public function topologicalOrder(): array
    {
        $visited    = [];
        $onStack    = [];
        $order      = [];

        foreach (array_keys($this->edges) as $template) {
            if (!isset($visited[$template])) {
                $this->dfs($template, $visited, $onStack, $order);
            }
        }

        return array_reverse($order);
    }

    /** Return direct dependencies of a template. @return string[] */
    public function dependenciesOf(string $template): array
    {
        return $this->edges[$template] ?? [];
    }

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    /**
     * @param Node[] $nodes
     * @param string[] &$deps
     */
    private function collectDeps(array $nodes, array &$deps): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof IncludeNode) {
                $deps[] = $node->template;
            }

            if ($node instanceof ComponentNode) {
                $deps[] = $node->name;
            }

            // Recurse into child node bodies
            foreach ($this->childBodies($node) as $body) {
                $this->collectDeps($body, $deps);
            }
        }
    }

    /** @return array<Node[]> */
    private function childBodies(Node $node): array
    {
        $bodies = [];

        $ref = new \ReflectionObject($node);
        foreach ($ref->getProperties() as $prop) {
            $type = $prop->getType();
            if ($type instanceof \ReflectionNamedType && $type->getName() === 'array') {
                $val = $prop->getValue($node);
                if (is_array($val) && !empty($val) && $val[0] instanceof Node) {
                    $bodies[] = $val;
                }
            }
        }

        return $bodies;
    }

    /**
     * @param array<string,bool> &$visited
     * @param array<string,bool> &$onStack
     * @param string[]           &$order
     */
    private function dfs(
        string $template,
        array  &$visited,
        array  &$onStack,
        array  &$order,
    ): void {
        $visited[$template] = true;
        $onStack[$template] = true;

        foreach ($this->edges[$template] ?? [] as $dep) {
            if (!isset($visited[$dep])) {
                $this->dfs($dep, $visited, $onStack, $order);
            } elseif (isset($onStack[$dep])) {
                // Find the cycle path
                $cycle = array_keys($onStack);
                $start = array_search($dep, $cycle, strict: true);
                throw new CircularDependencyException(
                    array_merge(array_slice($cycle, $start), [$dep])
                );
            }
        }

        unset($onStack[$template]);
        $order[] = $template;
    }
}
