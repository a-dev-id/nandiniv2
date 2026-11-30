<?php

use App\Models\BlogNews;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FROM = 'Go Tyme';

    private const TO = 'Wellness';

    public function up(): void
    {
        $blog = DB::table('blog_news')->where('slug', BlogNews::LEGACY_GO_TYME_SLUG)->first()
            ?? DB::table('blog_news')->where('slug', BlogNews::WELLNESS_RETREAT_SLUG)->first();

        if (! $blog) {
            return;
        }

        // Image file paths keep "go-tyme" so the photos keep loading; the old URLs redirect (routes/web.php).
        DB::transaction(function () use ($blog): void {
            DB::table('blog_news')->where('id', $blog->id)->update(['slug' => BlogNews::WELLNESS_RETREAT_SLUG]);

            $this->replaceIn('blog_news', [$blog->id], [
                'title', 'subtitle', 'excerpt', 'description', 'hero_image_alt', 'card_image_alt', 'meta_title', 'meta_description',
            ]);

            $sectionIds = DB::table('blog_news_sections')->where('blog_news_id', $blog->id)->pluck('id')->all();
            $this->replaceIn('blog_news_sections', $sectionIds, ['title', 'subtitle', 'description', 'items']);

            $imageIds = DB::table('blog_news_section_images')->whereIn('blog_news_section_id', $sectionIds)->pluck('id')->all();
            $this->replaceIn('blog_news_section_images', $imageIds, ['image_alt']);

            // Without a date the article sorts after every other post, on the last list page.
            if ($blog->published_at === null) {
                DB::table('blog_news')->where('id', $blog->id)->update([
                    'published_at' => substr((string) ($blog->created_at ?? now()), 0, 10),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Editorial content is retained on rollback to avoid data loss.
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $columns
     */
    private function replaceIn(string $table, array $ids, array $columns): void
    {
        foreach (DB::table($table)->whereIn('id', $ids)->get(['id', ...$columns]) as $row) {
            $changes = [];

            foreach ($columns as $column) {
                if (is_string($row->{$column}) && str_contains($row->{$column}, self::FROM)) {
                    $changes[$column] = str_replace(self::FROM, self::TO, $row->{$column});
                }
            }

            if ($changes !== []) {
                DB::table($table)->where('id', $row->id)->update($changes);
            }
        }
    }
};
