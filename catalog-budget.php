<?php
defined('ABSPATH') || exit;

/** Reads the visitor's budget ("телефоны до 3000") and the TMT/USD rate. No database access. */
final class Ulgamdagal_Catalog_Budget {
    const NUMBER = '(?<![\p{L}\p{N}.,])(\d{1,3}(?:[ \x{00A0}\x{202F}.,]\d{3})+(?!\d)|\d+)(?:\s*(тысяч\p{L}*|тыс\.?|к|k|müň|muň)(?!\p{L}))?';
    const CURRENCY = '(?:\s*(манат\p{L}*|mana[td]\p{L}*|тмт|tmt|м|m|долл\p{L}*|dollar\p{L}*|бакс\p{L}*|usd|у\.\s?е\.?|\$)(?!\p{L}))?';
    // A number followed by one of these is a specification, a date or a term, not money.
    const UNITS = '(?!\d|[.,:]\d|\s*(?:%|"|″|(?:gb|tb|mb|гб|тб|мб|гигабайт\p{L}*|мач|mah|мп|mp|мегапикс\p{L}*|гц|hz|вт|дюйм\p{L}*|мм|см|кг|мес|месяц\p{L}*|день|дня|дней|час|часа|часов|год|года|году|лет|г|шт|штук\p{L}*|в\s+месяц|\/\s*мес\p{L}*)(?!\p{L})))';

    /**
     * @param string $message Normalized (lower-case) message.
     * @param bool $correction The previous question had a budget, so a bare number changes it.
     * @return array|null min, max, currency ('TMT', 'USD' or '' when not named), rest = message without the budget.
     */
    public static function parse($message, $correction = false) {
        $message = (string) $message;
        if (preg_match('/доставк|взнос|еже?месячн|(?:в|за)\s+месяц/u', $message)) { return null; }
        $n = self::NUMBER . self::CURRENCY . self::UNITS;
        $max_words = '(?:до|не\s+(?:дороже|более|больше|выше)|дешевле|меньше|менее|в\s+пределах|максимум|в\s+районе|бюджет\p{L}*|under|up\s+to|below)(?:\s*[-:–—]|\s+(?:чем|до|за|около|в))?\s*';
        $found = null;
        if (preg_match('/(?<!\p{L})(?:от|from)\s*' . $n . '\s*(?:до|to|[-–—])\s*' . $n . '/iu', $message, $m, PREG_UNMATCHED_AS_NULL)) {
            $found = self::range($m);
        } elseif (preg_match('/' . $n . '\s*[-–—]\s*' . $n . '/iu', $message, $m, PREG_UNMATCHED_AS_NULL) && !empty($m[6])) {
            $found = self::range($m);
        } elseif (preg_match('/(?<!\p{L})' . $max_words . $n . '/iu', $message, $m, PREG_UNMATCHED_AS_NULL)) {
            $found = array('min' => 0, 'max' => self::amount($m[1], $m[2]), 'currency' => self::currency($m[3]));
        } elseif (preg_match('/' . $n . '\s*(?:-?\s*(?:a|e)\s+)?(?:çenli|cenli|(?:-?(?:dan|den)\s+)?arzan)/iu', $message, $m, PREG_UNMATCHED_AS_NULL)) {
            $found = array('min' => 0, 'max' => self::amount($m[1], $m[2]), 'currency' => self::currency($m[3]));
        } elseif (preg_match('/(?<!\p{L})(?:за|на)\s*' . $n . '/iu', $message, $m, PREG_UNMATCHED_AS_NULL) && !empty($m[3])) {
            $found = array('min' => 0, 'max' => self::amount($m[1], $m[2]), 'currency' => self::currency($m[3]));
        } elseif (preg_match('/(?<!\p{L})(?:от|дороже|не\s+(?:дешевле|менее|меньше))\s*' . $n . '/iu', $message, $m, PREG_UNMATCHED_AS_NULL)) {
            $found = array('min' => self::amount($m[1], $m[2]), 'max' => 0, 'currency' => self::currency($m[3]));
        } elseif ($correction) {
            // '3000 а не 30000', 'я имел в виду 3000 манат': only a new amount, no other subject.
            $text = preg_replace('/(?<!\p{L})не\s*' . $n . '/iu', ' ', $message);
            $words = preg_replace('/' . $n . '/iu', ' ', $text, -1, $count);
            $words = preg_replace('/(?<!\p{L})(?:а|я|нет|не|же|это|ну|мой|имел\p{L}*|имею|в|виду|сказал\p{L}*|написал\p{L}*|говорю|просил\p{L}*|именно|нужно|надо)(?!\p{L})/iu', ' ', $words);
            if ($count === 1 && !preg_match('/[\p{L}\p{N}]/u', $words) && preg_match('/' . $n . '/iu', $text, $m, PREG_UNMATCHED_AS_NULL)) {
                $found = array('min' => 0, 'max' => self::amount($m[1], $m[2]), 'currency' => self::currency($m[3]));
                $m = array($message);
            }
        }
        if (!$found || ($found['min'] <= 0 && $found['max'] <= 0)) { return null; }
        // Small numbers and memory sizes without a currency are not prices ('до 5', 'до 256').
        $largest = max($found['min'], $found['max']);
        if ($found['currency'] === '' && ($largest < 100 || in_array($largest, array(128.0, 256.0, 512.0), true))) { return null; }
        if ($found['max'] > 0 && $found['min'] > $found['max']) { list($found['min'], $found['max']) = array($found['max'], $found['min']); }
        $rest = str_replace($m[0], ' ', $message);
        $found['rest'] = trim(preg_replace('/\s+/u', ' ', preg_replace('/(?<!\p{L})(?:манат\p{L}*|mana[td]\p{L}*|тмт|tmt|бюджет\p{L}*|цен\p{L}*|стоимост\p{L}*)(?!\p{L})/iu', ' ', $rest)));
        return $found;
    }

    private static function range($m) {
        $currency = self::currency($m[6]) ?: self::currency($m[3]);
        // '2-3 тысячи' means 2000-3000.
        return array('min' => self::amount($m[1], $m[2] ?? $m[5]), 'max' => self::amount($m[4], $m[5]), 'currency' => $currency);
    }

    private static function amount($digits, $thousands) {
        return (float) preg_replace('/\D+/', '', (string) $digits) * ($thousands ? 1000 : 1);
    }

    private static function currency($text) {
        if (!$text) { return ''; }
        return preg_match('/^(?:манат|mana[td]|тмт|tmt|м$|m$)/iu', $text) ? 'TMT' : 'USD';
    }

    /** TMT for 1 USD: the setting first, then an explicit rate in the owner's own texts. 0 = unknown. */
    public static function rate($settings) {
        $rate = (float) ($settings['usd_rate'] ?? 0);
        if ($rate <= 0) {
            $texts = array($settings['store_info'] ?? '');
            foreach ((array) ($settings['knowledge_pages'] ?? array()) as $id) {
                $page = get_post($id);
                if ($page && $page->post_type === 'page' && $page->post_status === 'publish' && empty($page->post_password)) {
                    $texts[] = Ulgamdagal_Knowledge_Sync::page_text($page, $settings);
                }
            }
            foreach ((array) ($settings['documents'] ?? array()) as $document) {
                if (!empty($document['enabled'])) { $texts[] = $document['text'] ?? ''; }
            }
            foreach ($texts as $text) {
                $rate = self::rate_from_text($text);
                if ($rate > 0) { break; }
            }
        }
        return (float) apply_filters('ulgamdagal_ai_usd_rate', $rate);
    }

    public static function rate_from_text($text) {
        // A date next to the rate ('курс на 25.12.2026: 18.30') is not the rate.
        $text = preg_replace('/(?<!\d)\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}(?!\d)/', '', (string) $text);
        $usd = '(?:usd|\$|долл\p{L}*|dollar\p{L}*)(?:\s+сша)?';
        $number = '(\d{1,3}(?:[.,]\d{1,4})?)(?!\d|[.,]\d|[ \-]*\d)';
        $tmt = '(?:tmt|тмт|манат\p{L}*|mana[td]\p{L}*|m|м)(?!\p{L})';
        $patterns = array(
            '(?<![\d.,])(?:1\s*' . $usd . '|\$\s*1)\s*(?:=|-|–|—|:|это|равен|равно)\s*' . $number,
            // A line that holds only the rate: 'Курс: 18.30', 'Доллар — 18.30 манат', 'Dollar kursy 18.30'.
            '^\s*(?:(?:курс|kurs)\p{L}*(?:\s+(?:валют\p{L}*|обмена))?|(?:1\s*)?' . $usd . '(?:\s+(?:курс|kurs)\p{L}*)?)\s*[:=–—-]?\s*' . $number . '\s*(?:' . $tmt . ')?\s*[.;]?\s*$',
            '(?<![\d.,])' . $number . '\s*' . $tmt . '\s*(?:за|\/|=)\s*(?:1\s*)?' . $usd,
            '(?:курс|kurs)\p{L}*\s+(?:обмена\s+)?(?:за\s+)?(?:1\s*)?' . $usd . '[^\d\n]{0,30}' . $number . '(?!\s*' . $usd . ')',
        );
        foreach ($patterns as $pattern) {
            if (preg_match('/' . $pattern . '/imu', (string) $text, $m)) {
                $rate = (float) str_replace(',', '.', $m[1]);
                if ($rate > 1) { return $rate; }
            }
        }
        return 0.0;
    }

    /** Multiplier from one currency to another, or 0 when it is unknown. */
    public static function factor($from, $to, $rate) {
        $from = $from === 'TMM' ? 'TMT' : $from;
        $to = $to === 'TMM' ? 'TMT' : $to;
        if ($from === $to) { return 1.0; }
        if ($rate > 0 && $from === 'USD' && $to === 'TMT') { return $rate; }
        if ($rate > 0 && $from === 'TMT' && $to === 'USD') { return 1 / $rate; }
        return 0.0;
    }

    /** 'телефонов' ~ 'Телефоны': the same word with another ending; 'смартфон' and 'telefon' are phones too. */
    public static function same_word($a, $b) {
        foreach (array('a', 'b') as $name) {
            $$name = function_exists('mb_strtolower') ? mb_strtolower($$name, 'UTF-8') : strtolower($$name);
            $$name = preg_replace('/^(?:смартфон|мобильник|telefon|smartfon|smartphone|phone)\p{L}*$/iu', 'телефон', $$name);
        }
        $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY);
        $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
        $common = 0;
        while (isset($a[$common], $b[$common]) && $a[$common] === $b[$common]) { $common++; }
        return $common >= 3 && $common >= max(count($a), count($b)) - 2;
    }
}
