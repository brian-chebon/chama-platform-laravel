<?php

use App\Domain\Groups\Models\Group;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;

arch('domain code declares strict types')
    ->expect('App\Domain')
    ->toUseStrictTypes();

arch('domain code has no debugging calls')
    ->expect('App\Domain')
    ->not->toUse(['dd', 'dump', 'ddd', 'var_dump', 'ray']);

arch('money is never a float in the ledger')
    ->expect('App\Domain\Ledger')
    ->not->toUse(['floatval', 'round', 'floor', 'ceil']);

it('makes every domain model tenant-owned except Group itself', function (): void {
    $tenantFree = [Group::class];
    $models = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/app/Domain')->path('/Models/')->name('*.php') as $file) {
        $class = 'App\\Domain\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (is_subclass_of($class, Model::class) && ! in_array($class, $tenantFree, true)) {
            $models[] = $class;
        }
    }

    expect($models)->not->toBeEmpty();

    foreach ($models as $model) {
        expect(in_array(BelongsToGroup::class, class_uses_recursive($model), true))
            ->toBeTrue("{$model} must use BelongsToGroup");
    }
});
