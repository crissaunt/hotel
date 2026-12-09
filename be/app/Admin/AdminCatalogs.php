<?php

namespace App\Admin;

use App\Admin\Catalogs\AmenityCatalog;
use App\Admin\Catalogs\Catalog;
use App\Admin\Catalogs\GuestPreferenceCatalog;
use App\Admin\Catalogs\PolicyCatalog;
use App\Admin\Catalogs\RateInclusionCatalog;
use App\Admin\Catalogs\RatePlanCatalog;
use App\Admin\Catalogs\RoleCatalog;
use App\Admin\Catalogs\RoomCatalog;
use App\Admin\Catalogs\RoomRateCatalog;
use App\Admin\Catalogs\RoomTypeCatalog;
use App\Admin\Catalogs\ServiceChargeCatalog;
use App\Admin\Catalogs\StaffAccountCatalog;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The admin portal's lists, by the key used in its URLs (`/api/admin/catalogs/{key}`). */
class AdminCatalogs
{
    /** @var array<string, class-string<Catalog<Model>>> */
    public const CATALOGS = [
        'rooms' => RoomCatalog::class,
        'roomTypes' => RoomTypeCatalog::class,
        'amenities' => AmenityCatalog::class,
        'rateTypes' => RatePlanCatalog::class,
        'roomRates' => RoomRateCatalog::class,
        'rateInclusions' => RateInclusionCatalog::class,
        'preferences' => GuestPreferenceCatalog::class,
        'serviceCharges' => ServiceChargeCatalog::class,
        'policies' => PolicyCatalog::class,
        'userRoles' => RoleCatalog::class,
        'staffAccounts' => StaffAccountCatalog::class,
    ];

    /** @return Catalog<Model> */
    public function for(string $key): Catalog
    {
        $class = self::CATALOGS[$key] ?? throw new NotFoundHttpException("No admin list named {$key}.");

        return app($class);
    }
}
