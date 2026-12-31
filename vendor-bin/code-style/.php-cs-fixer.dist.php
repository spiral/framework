<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

$root = \dirname(__DIR__, 2);

return \Spiral\CodeStyle\Builder::create()
    ->include($root . '/src')
    ->include($root . '/tests')
    ->include(__FILE__)
    ->exclude($root . '/src/Core/tests/Fixtures')
    ->exclude($root . '/src/Tokenizer/tests')
    ->exclude($root . '/src/Prototype/tests')
    ->exclude($root . '/src/Snapshots/tests')
    ->exclude($root . '/src/Core/tests/Internal/Proxy/ProxyClassRendererTest.php')
    ->exclude($root . '/src/Core/tests/Exception/ClosureRendererTraitTest.php')
    ->cache('./runtime/php-cs-fixer.cache')
    ->allowRisky(true)
    ->build();
