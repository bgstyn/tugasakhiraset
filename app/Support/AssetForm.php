<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AssetForm
{
    public static function options(): array
    {
        return [
            'locations' => Location::orderBy('lantai')->orderBy('kode_ruangan')->get(),
            'categories' => collect(['Laptop', 'PC Desktop', 'Monitor', 'Printer / Scanner', 'Server', 'Networking', 'Aksesoris', 'Lainnya'])
                ->merge(Asset::whereNotNull('category')->distinct()->pluck('category'))->filter()->unique()->values(),
            'custodians' => User::orderBy('name')->pluck('name')
                ->merge(Asset::whereNotNull('current_user')->distinct()->pluck('current_user'))->filter()->unique()->sort()->values(),
            'buildings' => collect(['Gedung TI'])
                ->merge(Asset::whereNotNull('building')->distinct()->pluck('building'))->filter()->unique()->sort()->values(),
        ];
    }

    /** Resolve the master location before validation; never trust a submitted floor. */
    public static function resolveLocation(Request $request, ?Asset $asset = null): void
    {
        $room = $request->validate(['room' => 'required|string|max:100'])['room'];
        $location = Location::where('kode_ruangan', $room)->first();

        if ($location) {
            $request->merge(['floor' => (string) $location->lantai]);

            return;
        }

        // Legacy locations remain editable, but cannot be assigned to new assets.
        if ($asset && $room === $asset->room) {
            $request->merge(['floor' => (string) $asset->floor]);

            return;
        }

        throw ValidationException::withMessages(['room' => 'Pilih ruangan dari daftar lokasi yang tersedia.']);
    }
}
