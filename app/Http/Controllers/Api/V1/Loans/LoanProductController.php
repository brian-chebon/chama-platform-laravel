<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loans;

use App\Domain\Loans\Models\LoanProduct;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LoanProductResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\ResponseFromFile;

#[Group('Loans')]
final class LoanProductController extends Controller
{
    #[Endpoint('List loan products', 'The loans this group offers now, by name. Rates are per month in basis points (100 = 1%).')]
    #[ResponseFromFile('docs/api/responses/loan-products.index.json')]
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', LoanProduct::class);

        return LoanProductResource::collection(LoanProduct::query()->where('active', true)->orderBy('name')->get());
    }
}
