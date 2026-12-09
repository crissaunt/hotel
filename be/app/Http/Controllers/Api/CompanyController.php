<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    /** Active accounts for booking; the client directory asks for inactive ones too. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CompanyResource::collection(Company::query()
            ->unless($request->boolean('include_inactive'), fn ($query) => $query->where('is_active', true))
            ->withCount('reservations as bookings')
            ->withMax('reservations as last_stay', 'check_out')
            ->orderBy('name')->get());
    }

    public function store(StoreCompanyRequest $request): CompanyResource
    {
        return new CompanyResource(Company::query()->create($request->validated()));
    }

    public function update(StoreCompanyRequest $request, Company $company): CompanyResource
    {
        $company->update($request->validated());

        return new CompanyResource($company);
    }
}
