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
            ['bg_classroom_sunset', 'Classroom Sunset', 'common', 90, 1, '#FDBA74', '#F472B6', 'Everyone else went home'],
            ['bg_summer_sky', 'Summer Sky', 'common', 90, 1, '#38BDF8', '#FFFFFF', 'Opening theme weather'],
            ['bg_manga_burst', 'Manga Impact', 'rare', 170, 1, '#FFFFFF', '#1E1B4B', 'The page where it all lands'],
            ['bg_torii_dusk', 'Torii at Dusk', 'rare', 200, 1, '#DC2626', '#7C3AED', 'Bow before you enter'],
            ['bg_lantern_festival', 'Lantern Festival', 'epic', 300, 1, '#1E1B4B', '#FBBF24', 'Meet me by the goldfish stall'],
            ['bg_moonlit_bamboo', 'Moonlit Bamboo', 'epic', 340, 1, '#0F3D3E', '#4ADE80', 'The duel starts at midnight'],
        ],
        'base' => [
            ['base_classic', 'Classic Mochi-Weeb', 'common', 0, 1, '#FDE7D3', '#F59E9E', 'Soft, round, ready'],
            ['base_matcha', 'Matcha Mochi', 'common', 60, 1, '#D9F99D', '#4D7C0F', 'Calm and lightly bitter'],
            ['base_midnight_neko', 'Midnight Neko', 'rare', 150, 1, '#374151', '#FACC15', 'Sleeps all day, wins all night'],
            ['base_frost_kit', 'Frost Kit', 'rare', 200, 1, '#E0F2FE', '#0284C7', 'Cool under pressure'],
            ['base_ember_spirit', 'Ember Spirit', 'epic', 350, 1, '#FDBA74', '#DC2626', 'Too warm to hug'],
            ['base_sakura_mochi', 'Sakura Mochi', 'common', 80, 1, '#FBCFE8', '#EC4899', 'Wrapped in spring'],
            ['base_galaxy_drop', 'Galaxy Drop', 'epic', 380, 1, '#818CF8', '#22D3EE', 'Fell from orbit, kept waving'],
            ['base_golden_mochi', 'Golden Mochi', 'legendary', 0, 45, '#FDE047', '#F59E0B', 'Pulled on the first try'],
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
            ['outfit_arcade_track', 'Arcade Track Jacket', 'common', 110, 1, '#0EA5E9', '#F43F5E', 'Warmed up since level one'],
            ['outfit_gakuran', 'Gakuran Uniform', 'common', 130, 1, '#272B3F', '#FBBF24', 'Delinquent with perfect grades'],
            ['outfit_sailor_uniform', 'Sailor Uniform', 'common', 140, 1, '#1E3A8A', '#EF4444', 'Transformation not included'],
            ['outfit_cafe_apron', 'Themed Cafe Apron', 'rare', 200, 1, '#3F3354', '#F9A8D4', 'Welcome home, guild master'],
            ['outfit_wave_happi', 'Great Wave Happi', 'rare', 210, 1, '#1D4ED8', '#BFDBFE', 'Carry the festival shrine'],
            ['outfit_dojo_gi', 'Dojo Training Gi', 'rare', 220, 1, '#F97316', '#1D4ED8', 'Ten thousand punches a day'],
            ['outfit_shinobi_vest', 'Shinobi Field Vest', 'rare', 240, 1, '#4D7C4A', '#A3B18A', 'Promoted after the exam arc'],
            ['outfit_neko_onesie', 'Neko Onesie', 'rare', 260, 1, '#FBBF6B', '#FDE047', 'Nine naps a day'],
            ['outfit_checker_haori', 'Checkered Haori', 'epic', 340, 1, '#7C3AED', '#2E1065', 'Breathe in, step forward'],
            ['outfit_sea_rover', 'Sea Rover Vest', 'epic', 350, 1, '#DC2626', '#FACC15', 'Looking for the big one'],
            ['outfit_star_mage', 'Star Mage Robe', 'epic', 380, 1, '#312E81', '#FDE68A', 'Level three spells, level nine drama'],
            ['outfit_spirit_robe', 'Spirit Guard Robe', 'epic', 390, 1, '#1F2233', '#A5B4FC', 'Night patrol, no overtime'],
            ['outfit_storm_coat', 'Thunderhead Coat', 'epic', 420, 1, '#1E2A4A', '#38BDF8', 'Forecast: dramatic entrance'],
            ['outfit_dragon_onesie', 'Dragon Onesie', 'epic', 430, 1, '#34D399', '#FBBF24', 'Small dragon, big opinions'],
            ['outfit_mecha_suit', 'Mecha Pilot Suit', 'legendary', 0, 28, '#F8FAFC', '#E11D48', 'Get in the robot'],
            ['outfit_star_knight', 'Star Knight Armor', 'legendary', 0, 38, '#94A3B8', '#FBBF24', 'Oath sworn, cape ironed'],
        ],
        'expression' => [
            ['expr_joy', 'Pure Joy', 'common', 0, 1, '#F59E0B', '#FDE68A', 'Eyes closed, heart full'],
            ['expr_wink', 'Cheeky Wink', 'common', 0, 1, '#F472B6', '#FDE047', 'It was me all along'],
            ['expr_determined', 'Battle Ready', 'common', 0, 1, '#F97316', '#FDE047', 'Third form incoming'],
            ['expr_tears', 'Ugly Crying', 'common', 0, 1, '#38BDF8', '#BAE6FD', 'That episode. You know the one'],
            ['expr_sleepy', 'Dozing Off', 'common', 50, 1, '#6366F1', '#C7D2FE', 'One more episode, they said'],
            ['expr_deadpan', 'Deadpan', 'common', 50, 1, '#64748B', '#CBD5E1', 'Seen it in the manga'],
            ['expr_shocked', 'Plot Twist', 'common', 70, 1, '#8B5CF6', '#DDD6FE', 'He was the teacher?!'],
            ['expr_pout', 'Tsundere Pout', 'common', 80, 1, '#FB7185', '#FECDD3', 'It is not like I care'],
            ['expr_shy', 'Flustered', 'rare', 120, 1, '#F43F5E', '#FECDD3', 'Notice me, senpai'],
            ['expr_angry', 'Rage Mode', 'rare', 130, 1, '#DC2626', '#FCA5A5', 'Who skipped the opening?'],
            ['expr_squee', 'Squee', 'rare', 130, 1, '#EC4899', '#FBCFE8', 'The ship is sailing'],
            ['expr_smug', 'Smug Genius', 'rare', 150, 1, '#14B8A6', '#99F6E4', 'All according to plan'],
            ['expr_dizzy', 'Knocked Out', 'rare', 150, 1, '#A855F7', '#E9D5FF', 'Counting chibi birds'],
            ['expr_heart_eyes', 'Best Character Found', 'epic', 240, 1, '#F43F5E', '#FDA4AF', 'Merch budget: gone'],
            ['expr_starry', 'Starstruck', 'epic', 260, 1, '#FACC15', '#FEF9C3', 'New season announced'],
            ['expr_villain', 'Villain Arc', 'legendary', 0, 18, '#7C3AED', '#F43F5E', 'They should have listened'],
        ],
        'eyes' => [
            ['eyes_ruby', 'Ruby Eyes', 'common', 60, 1, '#DC2626', '#FCA5A5', 'A little dangerous'],
            ['eyes_amber', 'Amber Eyes', 'common', 60, 1, '#D97706', '#FDE68A', 'Warm until provoked'],
            ['eyes_sapphire', 'Sapphire Eyes', 'common', 60, 1, '#2563EB', '#BFDBFE', 'Deep as the sea arc'],
            ['eyes_emerald', 'Emerald Eyes', 'common', 60, 1, '#059669', '#A7F3D0', 'Childhood friend energy'],
            ['eyes_violet', 'Violet Eyes', 'common', 60, 1, '#7C3AED', '#DDD6FE', 'Mysterious transfer student'],
            ['eyes_dragon_slit', 'Dragon Eyes', 'rare', 180, 1, '#CA8A04', '#FEF08A', 'Sealed bloodline'],
            ['eyes_odd', 'Mismatched Eyes', 'epic', 280, 1, '#DC2626', '#2563EB', 'One curse, one blessing'],
            ['eyes_star_pupil', 'Starlit Eyes', 'epic', 300, 1, '#DB2777', '#FEF08A', 'Born for the stage'],
            ['eyes_love', 'Lovestruck Eyes', 'epic', 300, 1, '#F472B6', '#FFF1F2', 'Confession scene ready'],
            ['eyes_ripple', 'Ripple Eyes', 'legendary', 0, 32, '#A78BFA', '#4C1D95', 'They see one move ahead'],
        ],
        'hair' => [
            ['hair_hero_spikes', 'Hero Spikes', 'common', 90, 1, '#2B2B40', '#8B8BB0', 'Gravity is a suggestion'],
            ['hair_soft_bob', 'Soft Bob', 'common', 90, 1, '#F9A8D4', '#FDE2F0', 'Library committee president'],
            ['hair_ahoge_fluff', 'Ahoge Fluff', 'common', 110, 1, '#9A6240', '#E7BE97', 'That one strand has a mind'],
            ['hair_curtain_part', 'Curtain Part', 'common', 110, 1, '#D6A35C', '#FBE7B8', 'Rival with good manners'],
            ['hair_hime_cut', 'Hime Cut', 'rare', 180, 1, '#312A4F', '#9D8FD1', 'Old money, older castle'],
            ['hair_cloud_curls', 'Cloud Curls', 'rare', 180, 1, '#C4B5FD', '#F3EEFF', 'Woke up like this'],
            ['hair_twin_tails', 'Twin Tails', 'rare', 220, 1, '#2DD4BF', '#F472B6', 'Swings on the beat'],
            ['hair_ocean_braids', 'Ocean Braids', 'rare', 220, 1, '#3B82F6', '#BFDBFE', 'Raised by the tide'],
            ['hair_silver_sweep', 'Silver Sweep', 'epic', 320, 1, '#DCE1EE', '#FFFFFF', 'Too strong for episode one'],
            ['hair_flame_crest', 'Flame Crest', 'epic', 330, 1, '#EF4444', '#FDBA74', 'Burns brighter when losing'],
            ['hair_split_dye', 'Split Dye', 'epic', 360, 1, '#F8FAFC', '#E11D48', 'Half hero, half storm'],
            ['hair_golden_upsweep', 'Golden Surge', 'legendary', 0, 22, '#FACC15', '#FFFBEB', 'Past the limit, again'],
        ],
        'face' => [
            ['face_round_glasses', 'Scholar Glasses', 'common', 60, 1, '#3B2F63', '#BAE6FD', 'Push them up before explaining'],
            ['face_sparkle_blush', 'Sparkle Blush', 'common', 80, 1, '#FB7185', '#BE123C', 'Main character moment'],
            ['face_hero_scar', 'Hero Scar', 'rare', 140, 1, '#F87171', '#7F1D1D', 'Every hero has a story'],
            ['face_scouter', 'Scouter Visor', 'rare', 220, 1, '#4ADE80', '#64748B', 'The reading is off the chart'],
            ['face_rune_mark', 'Rune Mark', 'epic', 340, 1, '#22D3EE', '#F8FAFC', 'The seal is loosening'],
            ['face_battle_eyes', 'Awakened Eyes', 'legendary', 0, 15, '#F43F5E', '#FB923C', 'Final arc unlocked'],
            ['face_nose_bandage', 'Nose Bandage', 'common', 50, 1, '#FDE68A', '#F8B4A0', 'Fought a door and won'],
            ['face_fox_whiskers', 'Fox Whiskers', 'common', 70, 1, '#7C2D12', '#F472B6', 'Drawn on, totally'],
            ['face_moon_mark', 'Moon and Stars', 'common', 80, 1, '#7C3AED', '#FDE047', 'Chosen by the night'],
            ['face_cloth_mask', 'Shinobi Mask', 'rare', 160, 1, '#334155', '#64748B', 'No one has seen under it'],
            ['face_cool_shades', 'Cool Shades', 'rare', 180, 1, '#1F2937', '#94A3B8', 'Deal with it, villain'],
            ['face_eyepatch', 'Sealed Eye Patch', 'rare', 190, 1, '#1E1B4B', '#F43F5E', 'My right eye aches'],
            ['face_monocle', 'Butler Monocle', 'epic', 260, 1, '#FBBF24', '#E0F2FE', 'Tea is served'],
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
            ['head_lucky_leaf', 'Lucky Leaf', 'common', 60, 1, '#84CC16', '#3F6212', 'Transforms into nothing'],
            ['head_artist_beret', 'Mangaka Beret', 'common', 100, 1, '#DC2626', '#FCA5A5', 'The deadline was yesterday'],
            ['head_flower_crown', 'Flower Crown', 'common', 130, 1, '#FBCFE8', '#FBBF24', 'Picked on the way to the boss'],
            ['head_frill_band', 'Frill Headband', 'rare', 150, 1, '#FFFFFF', '#F472B6', 'Table for one?'],
            ['head_headphones', 'Studio Headphones', 'rare', 190, 1, '#F43F5E', '#FDE047', 'Openings on repeat'],
            ['head_pilot_goggles', 'Pilot Goggles', 'rare', 200, 1, '#92602E', '#7DD3FC', 'Ready for the digital world'],
            ['head_mochi_slime', 'Baby Slime', 'epic', 320, 1, '#60A5FA', '#F9A8D4', 'Weakest monster, best friend'],
            ['head_moon_tiara', 'Moon Tiara', 'epic', 340, 1, '#FBBF24', '#EC4899', 'In the name of bedtime'],
            ['head_tiny_tophat', 'Phantom Top Hat', 'epic', 340, 1, '#1E1B4B', '#F43F5E', 'Stole the show, literally'],
            ['head_dragon_horns', 'Dragon Horns', 'legendary', 0, 26, '#6D28D9', '#FBBF24', 'Three thousand years old'],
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
            ['acc_onigiri', 'Onigiri', 'common', 70, 1, '#FFFFFF', '#1F2937', 'Not a jelly donut'],
            ['acc_taiyaki', 'Taiyaki', 'common', 80, 1, '#E2A04A', '#9A5B1E', 'Head first or tail first?'],
            ['acc_manga_volume', 'Volume One', 'common', 100, 1, '#8B5CF6', '#FDE047', 'Read right to left'],
            ['acc_idol_mic', 'Idol Mic', 'rare', 170, 1, '#F9A8D4', '#7C3AED', 'Tonight is for you'],
            ['acc_wagasa', 'Paper Umbrella', 'rare', 200, 1, '#DC2626', '#FEF3C7', 'Share it in the rain'],
            ['acc_star_wand', 'Star Wand', 'rare', 230, 1, '#FDE047', '#F472B6', 'Thirty-second transformation'],
            ['acc_fox_tails', 'Fox Spirit Tails', 'epic', 460, 1, '#FB923C', '#FFF7ED', 'Grows one per century'],
            ['acc_demon_wings', 'Little Demon Wings', 'epic', 440, 1, '#4C1D95', '#F472B6', 'Mostly for decoration'],
            ['acc_angel_wings', 'Guardian Wings', 'legendary', 0, 42, '#FFFFFF', '#BAE6FD', 'Feathers in every finale'],
        ],
        'aura' => [
            ['aura_sakura_drift', 'Petal Drift', 'common', 120, 1, '#F9A8D4', '#BE185D', 'Spring follows you'],
            ['aura_spirit_flames', 'Spirit Flames', 'rare', 220, 1, '#60A5FA', '#E0F2FE', 'Friendly little ghosts'],
            ['aura_shadow_mist', 'Ink Shadow Mist', 'rare', 260, 1, '#4C1D95', '#A78BFA', 'Something stirs below'],
            ['aura_lightning', 'Crackling Sparks', 'epic', 360, 1, '#FDE047', '#38BDF8', 'Static before the strike'],
            ['aura_kanji_orbs', 'Glyph Orbs', 'epic', 420, 1, '#C4B5FD', '#3B0764', 'Four words of power'],
            ['aura_golden_power', 'Golden Power', 'legendary', 0, 40, '#FBBF24', '#FEF08A', 'Limit broken'],
            ['aura_fireflies', 'Firefly Night', 'common', 110, 1, '#BEF264', '#FEF9C3', 'Summer episode glow'],
            ['aura_heartbeat', 'Doki Doki', 'rare', 180, 1, '#FB7185', '#FBCFE8', 'Can they hear it?'],
            ['aura_snowfall', 'First Snow', 'rare', 200, 1, '#FFFFFF', '#60A5FA', 'The quiet episode'],
            ['aura_speed_lines', 'Speed Lines', 'epic', 330, 1, '#1E1B4B', '#F43F5E', 'Dramatic standing still'],
            ['aura_dragon_fire', 'Dragon Fire', 'legendary', 0, 36, '#EF4444', '#FDE047', 'The ground gave up first'],
        ],
        'frame' => [
            ['frame_guild_basic', 'Guild Border', 'common', 0, 1, '#1E1B4B', '#C7D2FE', 'Member in good standing'],
            ['frame_sakura_ring', 'Sakura Ring', 'rare', 140, 1, '#F9A8D4', '#BE185D', 'Bloom around the edges'],
            ['frame_manga_panel', 'Manga Panel', 'epic', 280, 1, '#111827', '#F9FAFB', 'Cue the speed lines'],
            ['frame_obsidian_flame', 'Obsidian Flame Frame', 'legendary', 0, 35, '#0B0B10', '#F43F5E', 'Earned at S-Rank'],
            ['frame_bamboo', 'Bamboo Ring', 'common', 100, 1, '#84CC16', '#365314', 'Cut before dawn'],
            ['frame_pixel_quest', 'Pixel Quest', 'rare', 160, 1, '#312E81', '#34D399', 'Insert coin'],
            ['frame_wave_crest', 'Wave Crest', 'rare', 180, 1, '#1D4ED8', '#DBEAFE', 'Rolling in'],
            ['frame_starry_gold', 'Starry Gold', 'epic', 300, 1, '#312E81', '#FBBF24', 'For the collector'],
        ],
    ];

    /** Owned by everyone. Which of them a new player wears is up to MascotWardrobeService. */
    private const DEFAULTS = [
        'bg_guild_slate', 'base_classic', 'outfit_recruit_tunic', 'frame_guild_basic',
        'expr_joy', 'expr_wink', 'expr_determined', 'expr_tears',
    ];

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
