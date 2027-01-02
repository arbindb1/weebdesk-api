<?php

namespace Database\Seeders;

use App\Models\MascotItem;
use Illuminate\Database\Seeder;

/** Mascot wardrobe catalog, original designs only. Upserted on `slug`, so it is safe to run again. */
class MascotItemSeeder extends Seeder
{
    /**
     * slot => [slug, name, rarity, price_coins, unlock_level, primary_hex, accent_hex, tagline].
     * Legendaries cost nothing: the Guild License level is the price.
     */
    private const ITEMS = [
        'background' => [
            ['bg_guild_slate', 'Guild Slate', 'common', 0, 1, '#334155', '#94A3B8', 'Where every recruit begins'],
            ['bg_sakura_drift', 'Sakura Drift', 'common', 80, 1, '#FBCFE8', '#DB2777', 'Petals on the walk to class'],
            ['bg_neon_district', 'Neon District', 'rare', 180, 1, '#1E1B4B', '#22D3EE', 'The city never logs off'],
            ['bg_starfall_shrine', 'Starfall Shrine', 'epic', 320, 1, '#312E81', '#FDE68A', 'Make a wish, then train'],
            ['bg_monarch_aura', 'Monarch Aura', 'legendary', 0, 50, '#1A0B2E', '#A855F7', 'The room bows first'],
        ],
        'base' => [
            ['base_classic', 'Classic Mochi-Weeb', 'common', 0, 1, '#FDE7D3', '#F59E9E', 'Soft, round, ready'],
            ['base_matcha', 'Matcha Mochi', 'common', 60, 1, '#D9F99D', '#4D7C0F', 'Calm and lightly bitter'],
            ['base_midnight_neko', 'Midnight Neko', 'rare', 150, 1, '#374151', '#FACC15', 'Sleeps all day, wins all night'],
            ['base_frost_kit', 'Frost Kit', 'rare', 200, 1, '#E0F2FE', '#0284C7', 'Cool under pressure'],
            ['base_ember_spirit', 'Ember Spirit', 'epic', 350, 1, '#FDBA74', '#DC2626', 'Too warm to hug'],
        ],
        'outfit' => [
            ['outfit_recruit_tunic', 'Recruit Tunic', 'common', 0, 1, '#A8A29E', '#57534E', 'Standard guild issue'],
            ['outfit_academy_blazer', 'Academy Blazer', 'common', 100, 1, '#1E3A8A', '#F8FAFC', 'Third seat by the window'],
            ['outfit_flame_haori', 'Flame Haori', 'rare', 220, 1, '#F97316', '#111827', 'Sleeves full of sparks'],
            ['outfit_star_idol', 'Star Idol Stagewear', 'epic', 400, 1, '#F472B6', '#FDE047', 'Encore guaranteed'],
            ['outfit_vanguard_coat', 'Vanguard Coat', 'legendary', 0, 10, '#7F1D1D', '#FBBF24', 'Earned at C-Rank'],
            ['outfit_red_scarf', 'Crimson Scarf', 'common', 90, 1, '#DC2626', '#7F1D1D', 'Always catches the wind'],
            ['outfit_mesh_scarf', 'Shadow Mesh Scarf', 'common', 120, 1, '#3F4A5A', '#9CA3AF', 'Quiet steps only'],
            ['outfit_sakura_kimono', 'Sakura Kimono', 'rare', 240, 1, '#F9A8D4', '#9D174D', 'Festival night wrap'],
            ['outfit_shadow_cloak', 'High Collar Cloak', 'epic', 380, 1, '#1F2937', '#DC2626', 'Enter dramatically'],
            ['outfit_battle_collar', 'Titan Battle Collar', 'epic', 420, 1, '#4338CA', '#FBBF24', 'Twice the collar, twice the power'],
            ['outfit_royal_cape', 'Royal Cape', 'legendary', 0, 20, '#B91C1C', '#FBBF24', 'Earned at B-Rank'],
        ],
        'face' => [
            ['face_round_glasses', 'Scholar Glasses', 'common', 60, 1, '#3B2F63', '#BAE6FD', 'Push them up before explaining'],
            ['face_sparkle_blush', 'Sparkle Blush', 'common', 80, 1, '#FB7185', '#BE123C', 'Main character moment'],
            ['face_hero_scar', 'Hero Scar', 'rare', 140, 1, '#F87171', '#7F1D1D', 'Every hero has a story'],
            ['face_scouter', 'Scouter Visor', 'rare', 220, 1, '#4ADE80', '#64748B', 'The reading is off the chart'],
            ['face_rune_mark', 'Rune Mark', 'epic', 340, 1, '#22D3EE', '#F8FAFC', 'The seal is loosening'],
            ['face_battle_eyes', 'Awakened Eyes', 'legendary', 0, 15, '#F43F5E', '#FB923C', 'Final arc unlocked'],
        ],
        'headwear' => [
            ['head_ribbon_band', 'Ribbon Headband', 'common', 60, 1, '#EF4444', '#FFFFFF', 'Tied tight, focus on'],
            ['head_straw_wanderer', 'Wanderer Hat', 'common', 90, 1, '#D6A756', '#7C2D12', 'Shade for the long road'],
            ['head_kitsune_mask', 'Kitsune Festival Mask', 'rare', 150, 1, '#F8FAFC', '#EF4444', 'Whisper of the shrine'],
            ['head_mage_hat', 'Apprentice Mage Hat', 'epic', 300, 1, '#4C1D95', '#FCD34D', 'One spell learned so far'],
            ['head_sovereign_crown', 'Sovereign Crown', 'legendary', 0, 50, '#F59E0B', '#7C3AED', 'Reserved for Monarchs'],
            ['head_shinobi_band', 'Shinobi Headband', 'common', 100, 1, '#1E3A8A', '#CBD5E1', 'Village pride'],
            ['head_oni_horns', 'Little Oni Horns', 'rare', 180, 1, '#EF4444', '#FDE68A', 'Mischief, but make it cute'],
            ['head_blaze_hair', 'Blaze Spikes', 'epic', 360, 1, '#FACC15', '#F97316', 'Charging for three episodes'],
            ['head_kabuto_crest', 'Kabuto Crest', 'epic', 380, 1, '#7F1D1D', '#FBBF24', 'Stand your ground'],
            ['head_spirit_halo', 'Spirit Halo', 'legendary', 0, 30, '#FDE68A', '#FFFFFF', 'Back from the other side'],
        ],
        'accessory' => [
            ['acc_bento_box', 'Lunch Bento', 'common', 70, 1, '#B91C1C', '#FDE68A', 'Packed with care'],
            ['acc_paper_fan', 'Festival Fan', 'common', 110, 1, '#F1F5F9', '#2563EB', 'Summer in one hand'],
            ['acc_glow_sticks', 'Cheer Glow Sticks', 'rare', 160, 1, '#22C55E', '#EC4899', 'Front row energy'],
            ['acc_familiar_orb', 'Familiar Orb', 'epic', 450, 1, '#67E8F9', '#6366F1', 'It follows you home'],
            ['acc_spirit_blade', 'Spirit Blade', 'legendary', 0, 25, '#C7D2FE', '#4F46E5', 'Earned at A-Rank'],
            ['acc_scroll', 'Secret Scroll', 'common', 90, 1, '#FDE68A', '#DC2626', 'Do not open in public'],
            ['acc_ramen_bowl', 'Midnight Ramen', 'common', 120, 1, '#DC2626', '#FBBF24', 'Extra egg, always'],
            ['acc_boba_cup', 'Matcha Boba', 'rare', 160, 1, '#BEF264', '#DB2777', 'Seventy percent sugar'],
            ['acc_talismans', 'Paper Talismans', 'epic', 320, 1, '#FEF3C7', '#DC2626', 'Ward off bad takes'],
            ['acc_katana_hilt', 'Ronin Katana', 'epic', 400, 1, '#334155', '#B91C1C', 'Sheathed until it matters'],
        ],
        'aura' => [
            ['aura_sakura_drift', 'Petal Drift', 'common', 120, 1, '#F9A8D4', '#BE185D', 'Spring follows you'],
            ['aura_spirit_flames', 'Spirit Flames', 'rare', 220, 1, '#60A5FA', '#E0F2FE', 'Friendly little ghosts'],
            ['aura_shadow_mist', 'Ink Shadow Mist', 'rare', 260, 1, '#4C1D95', '#A78BFA', 'Something stirs below'],
            ['aura_lightning', 'Crackling Sparks', 'epic', 360, 1, '#FDE047', '#38BDF8', 'Static before the strike'],
            ['aura_kanji_orbs', 'Glyph Orbs', 'epic', 420, 1, '#C4B5FD', '#3B0764', 'Four words of power'],
            ['aura_golden_power', 'Golden Power', 'legendary', 0, 40, '#FBBF24', '#FEF08A', 'Limit broken'],
        ],
        'frame' => [
            ['frame_guild_basic', 'Guild Border', 'common', 0, 1, '#1E1B4B', '#C7D2FE', 'Member in good standing'],
            ['frame_sakura_ring', 'Sakura Ring', 'rare', 140, 1, '#F9A8D4', '#BE185D', 'Bloom around the edges'],
            ['frame_manga_panel', 'Manga Panel', 'epic', 280, 1, '#111827', '#F9FAFB', 'Cue the speed lines'],
            ['frame_obsidian_flame', 'Obsidian Flame Frame', 'legendary', 0, 35, '#0B0B10', '#F43F5E', 'Earned at S-Rank'],
        ],
    ];

    private const DEFAULTS = ['bg_guild_slate', 'base_classic', 'outfit_recruit_tunic', 'frame_guild_basic'];

    public function run(): void
    {
        $now = now();
        $rows = [];

        foreach (self::ITEMS as $slot => $items) {
            foreach ($items as $order => [$slug, $name, $rarity, $price, $level, $primary, $accent, $tagline]) {
                $rows[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'slot' => $slot,
                    'rarity' => $rarity,
                    'price_coins' => $price,
                    'unlock_level' => $level,
                    'is_default' => in_array($slug, self::DEFAULTS, true),
                    'asset_key' => $slug,
                    'metadata' => json_encode(['primary_hex' => $primary, 'accent_hex' => $accent, 'tagline' => $tagline]),
                    'sort_order' => ($order + 1) * 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        // `is_active` is left out so a re-run keeps items that were switched off.
        MascotItem::upsert($rows, ['slug'], [
            'name', 'slot', 'rarity', 'price_coins', 'unlock_level', 'is_default',
            'asset_key', 'metadata', 'sort_order', 'updated_at',
        ]);
    }
}
