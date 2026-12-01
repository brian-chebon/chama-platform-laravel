<?php

declare(strict_types=1);

/*
| Architecture rules. These run with the normal suite, so a rule broken anywhere fails CI.
| Domain rules from CLAUDE.md (tenancy, ledger) are added here as those modules land.
*/

// No debugging leftovers (dd, dump, ray, var_dump...) and no deprecated PHP functions.
arch('php')->preset()->php();

// No eval, md5/sha1 for secrets, unserialize of input, shell execution helpers, etc.
arch('security')->preset()->security();

// Laravel conventions: controllers, requests, models, middleware live where Laravel expects them.
// The domain layer (app/Domain/<Context>/{Models,Console,...}) is organised by context instead; tests/Arch/DomainArchTest.php
// holds its rules.
arch('laravel')->preset()->laravel()->ignoring('App\\Domain');

arch('application code declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('env() is only read in config files')
    ->expect('env')
    ->not->toBeUsedIn(['App', 'Database', 'Tests']);
