<?php

use App\Support\HomepageCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Exact phrases only, so wording already edited in the CMS is left alone.
     */
    private const REPLACEMENTS = [
        'subtitle' => [
            'A Luxury Jungle Resort in Payangan, Greater Ubud, Bali' => 'A Luxury Jungle Resort in Ubud, Bali',
        ],
        'description' => [
            'Banjar Susut, Desa Buahan, Payangan, within the greater Ubud area of Bali' => 'Banjar Susut, Desa Buahan, within the greater Ubud area of Bali',
            'curated cultural and nature-led activities<br>' => 'curated cultural and nature-led activities.<br>',
        ],
        'meta_description' => [
            'luxury jungle resort in Payangan, Ubud, Bali' => 'luxury jungle resort in Ubud, Bali',
        ],
    ];

    public function up(): void
    {
        $page = DB::table('pages')->where('id', 1)->first();

        if (! $page) {
            return;
        }

        $changes = [];

        foreach (self::REPLACEMENTS as $column => $phrases) {
            $updated = strtr((string) $page->{$column}, $phrases);

            if ($updated !== (string) $page->{$column}) {
                $changes[$column] = $updated;
            }
        }

        if ($changes !== []) {
            DB::table('pages')->where('id', 1)->update($changes);
            HomepageCache::forget();
        }
    }

    public function down(): void
    {
        // Editorial content is retained on rollback.
    }
};
