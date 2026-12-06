<?php

namespace Tests\Support;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The classes a PHP file names (imports, new, static calls, ::class, types, extends, catch…), resolved the way PHP
 * resolves them. Functions and constants are left out. Used by ModuleWallsTest to keep industry modules apart.
 */
final class ClassRefs
{
    /** @return list<array{name: string, line: int}> */
    public static function of(string $file): array
    {
        $parser = (new ParserFactory)->createForHostVersion();
        $ast = $parser->parse((string) file_get_contents($file)) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $ast = $traverser->traverse($ast);

        $collector = new class extends NodeVisitorAbstract
        {
            /** @var list<array{name: string, line: int}> */
            public array $refs = [];

            /** @var \SplObjectStorage<Node, true> */
            private \SplObjectStorage $skip;

            public function __construct()
            {
                $this->skip = new \SplObjectStorage;
            }

            public function enterNode(Node $node)
            {
                if ($node instanceof Node\Expr\FuncCall || $node instanceof Node\Expr\ConstFetch) {
                    if ($node->name instanceof Node\Name) {
                        $this->skip[$node->name] = true;
                    }
                }
                if ($node instanceof Node\Stmt\Use_ && $node->type !== Node\Stmt\Use_::TYPE_NORMAL) {
                    foreach ($node->uses as $u) {
                        $this->skip[$u->name] = true;
                    }
                }
                if ($node instanceof Node\Stmt\GroupUse && $node->type !== Node\Stmt\Use_::TYPE_NORMAL) {
                    $this->skip[$node->prefix] = true;
                }
                if ($node instanceof Node\UseItem && ! isset($this->skip[$node->name]) && $node->type !== Node\Stmt\Use_::TYPE_FUNCTION && $node->type !== Node\Stmt\Use_::TYPE_CONSTANT) {
                    $this->skip[$node->name] = true; // counted here, not again as a plain name
                    $this->refs[] = ['name' => $node->name->toString(), 'line' => $node->getStartLine()];
                }
                if ($node instanceof Node\Name\FullyQualified && ! isset($this->skip[$node])) {
                    $this->refs[] = ['name' => $node->toString(), 'line' => $node->getStartLine()];
                }

                return null;
            }
        };
        $walk = new NodeTraverser;
        $walk->addVisitor($collector);
        $walk->traverse($ast);

        return $collector->refs;
    }

    /** @return list<string> every .php file under the given folders */
    public static function phpFiles(string ...$dirs): array
    {
        $out = [];
        foreach ($dirs as $dir) {
            if (is_file($dir)) {
                $out[] = $dir;

                continue;
            }
            if (! is_dir($dir)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                    $out[] = $f->getPathname();
                }
            }
        }
        sort($out);

        return $out;
    }
}
