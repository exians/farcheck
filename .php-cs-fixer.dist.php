<?php

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setRules(['@PER-CS' => true, 'no_unused_imports' => true, 'ordered_imports' => true])
    ->setFinder(Finder::create()
        ->in(['app', 'bootstrap', 'config', 'database', 'docker', 'routes', 'tests'])
        ->exclude('cache'));
