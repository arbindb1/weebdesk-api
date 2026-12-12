<?php

namespace Database\Seeders\Data;

/**
 * Red-flag tags for well-known characters. Tag keys come from config('redflags.weights'); more
 * and heavier tags give a worse score. Applied only to characters that are already synced.
 */
final class RedFlagData
{
    /** @return list<array{string, list<string>}> character name, tags */
    public static function all(): array
    {
        return [
            ['Yuno Gasai', ['yandere', 'obsessive', 'stalker', 'violent']],
            ['Light Yagami', ['manipulative', 'pathological_liar', 'violent']],
            ['Lelouch Lamperouge', ['manipulative', 'pathological_liar']],
            ['Sosuke Aizen', ['manipulative', 'betrayer', 'pathological_liar', 'sadistic']],
            ['Johan Liebert', ['manipulative', 'sadistic', 'violent']],
            ['Hisoka Morow', ['sadistic', 'obsessive', 'reckless']],
            ['Makima', ['manipulative', 'sadistic', 'pathological_liar']],
            ['Dio Brando', ['manipulative', 'violent', 'sadistic', 'betrayer']],
            ['Gin Ichimaru', ['betrayer', 'manipulative', 'pathological_liar']],
            ['Orochimaru', ['manipulative', 'sadistic', 'obsessive']],
            ['Madara Uchiha', ['manipulative', 'violent', 'betrayer']],
            ['Sasuke Uchiha', ['obsessive', 'betrayer', 'reckless']],
            ['Griffith', ['manipulative', 'betrayer', 'obsessive']],
            ['Eren Yeager', ['violent', 'obsessive', 'reckless']],
            ['Misa Amane', ['obsessive', 'jealous', 'stalker']],
            ['Shuu Tsukiyama', ['obsessive', 'stalker', 'sadistic']],
            ['Himiko Toga', ['yandere', 'stalker', 'violent', 'obsessive']],
            ['Tomura Shigaraki', ['violent', 'sadistic']],
            ['Meruem', ['violent', 'sadistic']],
            ['Frieza', ['sadistic', 'violent']],
            ['Vegeta', ['violent', 'jealous', 'reckless']],
            ['Kurumi Tokisaki', ['yandere', 'manipulative', 'violent']],
            ['Kyubey', ['manipulative', 'pathological_liar']],
            ['Homura Akemi', ['obsessive', 'manipulative']],
            ['Mello', ['reckless', 'jealous', 'violent']],
            ['Reiner Braun', ['betrayer', 'violent']],
            ['Kenpachi Zaraki', ['violent', 'reckless']],
            ['Katsuki Bakugo', ['violent', 'reckless', 'jealous']],
            ['Denji', ['reckless']],
            ['Power', ['pathological_liar', 'reckless']],
            ['Monkey D. Luffy', ['reckless']],
            ['Natsu Dragneel', ['reckless']],
            ['Guts', ['violent', 'reckless']],
            ['Gendo Ikari', ['manipulative', 'betrayer', 'pathological_liar']],
            ['Kotonoha Katsura', ['yandere', 'jealous', 'violent']],
            ['Makoto Itou', ['manipulative', 'betrayer', 'pathological_liar']],
            ['Kirei Kotomine', ['sadistic', 'manipulative', 'betrayer']],
            ['Gilgamesh', ['sadistic', 'reckless']],
            ['Zero Two', ['jealous', 'reckless', 'obsessive']],
            ['Aqua', ['reckless']],
            ['Kazuma Satou', ['manipulative', 'reckless']],
            ['Subaru Natsuki', ['obsessive', 'reckless']],
            ['Ram', ['jealous']],
            ['Petelgeuse Romanee-Conti', ['obsessive', 'sadistic', 'violent']],
            ['Ryomen Sukuna', ['sadistic', 'violent']],
            ['Toji Fushiguro', ['violent', 'reckless']],
            ['Muzan Kibutsuji', ['sadistic', 'manipulative', 'violent']],
            ['Doma', ['sadistic', 'pathological_liar', 'manipulative']],
            ['All For One', ['manipulative', 'violent', 'betrayer']],
            ['Endeavor', ['violent', 'obsessive']],
            ['Obito Uchiha', ['manipulative', 'betrayer', 'violent']],
            ['Danzo Shimura', ['manipulative', 'betrayer', 'violent']],
            ['Kabuto Yakushi', ['manipulative', 'betrayer', 'obsessive']],
            ['Yami Sukehiro', ['reckless']],
            ['Ken Kaneki', ['violent', 'obsessive']],
            ['Gon Freecss', ['reckless', 'obsessive']],
            ['Killua Zoldyck', ['violent', 'jealous']],
            ['Alucard', ['sadistic', 'violent']],
            ['Beerus', ['reckless', 'violent']],
            ['Yor Forger', ['violent']],
            ['Itachi Uchiha', ['manipulative', 'violent']],
            ['Edward Elric', ['reckless', 'violent']],
        ];
    }
}
