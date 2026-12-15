<?php

namespace App\Models;

use App\Models\Concerns\HasVotes;
use Database\Factories\TierListFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $description
 * @property list<array{tier: string, anime_id: int}> $items
 * @property string $post_type
 * @property array<string, mixed>|null $metadata
 * @property int $upvotes_count
 * @property int $downvotes_count
 * @property int $comments_count
 * @property Carbon|null $created_at
 */
class TierList extends Model
{
    /** @use HasFactory<TierListFactory> */
    use HasFactory, HasVotes;

    public const POST_TYPES = ['standard', 'game_result', 'guild_license'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['items' => 'array', 'metadata' => 'array'];
    }

    /**
     * Fetch the anime referenced by the items of all given lists in one query
     * and attach them to each list as the `itemAnime` relation, keyed by id.
     *
     * @param  Collection<int, TierList>  $tierLists
     */
    public static function loadItemAnime(Collection $tierLists): void
    {
        $ids = [];

        foreach ($tierLists as $tierList) {
            array_push($ids, ...array_column($tierList->items, 'anime_id'));
        }

        $anime = Anime::query()
            ->select(['id', 'title', 'title_english', 'image_url'])
            ->whereIn('id', array_unique($ids))
            ->get()
            ->keyBy('id');

        foreach ($tierLists as $tierList) {
            $tierList->setRelation('itemAnime', $anime);
        }
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }
}
