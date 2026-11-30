<?php
/*
 * One ranking for "Most popular" and "Trending": the Weighted Engagement Score with time decay.
 *
 *   E = (V x 1) + (S x 2) + (R x 3) + (C x 4) + (F x 5) + (SH x 6)
 *       V  = views of the listing
 *       S  = searches that match the listing's name ("bamboo" counts for every listing named Bamboo ...)
 *       R  = ratings (every visible review)
 *       C  = written comments (a review with text counts as a rating AND a comment)
 *       F  = saves to favourites
 *       SH = shares
 *
 *   T = sum over every interaction of  weight x e^(-lambda x t)      (t = age in days, today = 0)
 *       lambda = ln 2 / 7, so an interaction counts half after 7 days, a quarter after 14 days, ...
 *       Only the last 90 days are read (after 90 days an interaction counts less than 0.02%).
 *
 * The listing with the highest T is #1. Equal T (1 decimal) is broken by comment sentiment, then shares a rank.
 * Generated sample reviews are excluded; bots and staff are never recorded in the first place.
 */
const KT_ENGAGEMENT_WEIGHTS = ['view' => 1, 'search' => 2, 'rating' => 3, 'comment' => 4, 'favorite' => 5, 'share' => 6];
const KT_ENGAGEMENT_HALF_LIFE_DAYS = 7;
const KT_ENGAGEMENT_WINDOW_DAYS = 90;
const KT_ENGAGEMENT_LABELS = ['view' => ['view', 'views'], 'search' => ['search', 'searches'], 'rating' => ['rating', 'ratings'],
    'comment' => ['comment', 'comments'], 'favorite' => ['favourite', 'favourites'], 'share' => ['share', 'shares']];

function kt_engagement_lambda(): float
{
    return log(2) / KT_ENGAGEMENT_HALF_LIFE_DAYS;
}

/** Lower-case words without accents or punctuation, for matching searches to listing names. */
function kt_engagement_words(string $text): array
{
    $text = mb_strtolower($text);
    $text = strtr($text, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ñ' => 'n']);
    return array_values(array_filter(preg_split('/[^a-z0-9]+/', $text), static fn($word) => $word !== ''));
}

/** A search matches a listing when every meaningful word of the search starts a word of the listing's name. */
function kt_engagement_search_matches(array $queryWords, array $nameWords): bool
{
    static $ignore = ['malvar', 'batangas', 'brgy', 'barangay', 'the', 'and', 'of', 'in', 'sa', 'ng', 'at', 'na'];
    $queryWords = array_values(array_filter($queryWords, static fn($word) => !in_array($word, $ignore, true) && strlen($word) >= 2));
    if (!$queryWords || strlen(implode('', $queryWords)) < 3) return false;
    foreach ($queryWords as $queryWord) {
        $found = false;
        foreach ($nameWords as $nameWord) if (str_starts_with($nameWord, $queryWord)) { $found = true; break; }
        if (!$found) return false;
    }
    return true;
}

/**
 * Scores for the given listings ([['type' => category key, 'id' => int, 'name' => string], ...]).
 * Returns ['type-id' => ['score' => T, 'counts' => [kind => n (last 90 days)], 'week' => [kind => n (last 7 days)],
 *          'raw' => E (last 90 days, no decay), 'week_raw' => E (last 7 days, no decay)]].
 */
function kt_engagement_scores(mysqli $conn, array $items): array
{
    $lambda = kt_engagement_lambda();
    $since = (new DateTimeImmutable('today'))->modify('-' . (KT_ENGAGEMENT_WINDOW_DAYS - 1) . ' days')->format('Y-m-d 00:00:00');
    $scores = [];
    foreach ($items as $item) {
        $scores[$item['type'] . '-' . (int) $item['id']] = ['score' => 0.0, 'raw' => 0, 'week_raw' => 0,
            'counts' => array_fill_keys(array_keys(KT_ENGAGEMENT_WEIGHTS), 0), 'week' => array_fill_keys(array_keys(KT_ENGAGEMENT_WEIGHTS), 0)];
    }
    $add = static function (string $key, string $kind, int $count, int $ageDays) use (&$scores, $lambda): void {
        if (!isset($scores[$key]) || $count <= 0) return;
        $weight = KT_ENGAGEMENT_WEIGHTS[$kind];
        $ageDays = max(0, $ageDays);
        $scores[$key]['score'] += $weight * $count * exp(-$lambda * $ageDays);
        $scores[$key]['raw'] += $weight * $count;
        $scores[$key]['counts'][$kind] += $count;
        if ($ageDays < 7) { $scores[$key]['week'][$kind] += $count; $scores[$key]['week_raw'] += $weight * $count; }
    };
    $tableExists = static function (string $table) use ($conn): bool {
        $result = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        return $result && $result->num_rows > 0;
    };
    $each = static function (string $sql) use ($conn, $since): array {
        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param('s', $since);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    };

    // V: views
    foreach ($each('SELECT item_type, item_id, DATEDIFF(CURDATE(), DATE(viewed_at)) age, COUNT(*) n FROM item_views WHERE viewed_at >= ? GROUP BY item_type, item_id, age') as $row) {
        $add($row['item_type'] . '-' . (int) $row['item_id'], 'view', (int) $row['n'], (int) $row['age']);
    }
    // R and C: every visible review is a rating; one with written text is also a comment
    if ($tableExists('item_reviews')) {
        foreach ($each("SELECT item_type, item_id, DATEDIFF(CURDATE(), DATE(created_at)) age, COUNT(*) n, SUM(TRIM(COALESCE(review_text, '')) <> '') c
                FROM item_reviews WHERE status = 'visible' AND (user_id IS NULL OR user_id NOT BETWEEN 2000000001 AND 2000000050) AND created_at >= ?
                GROUP BY item_type, item_id, age") as $row) {
            $key = $row['item_type'] . '-' . (int) $row['item_id'];
            $add($key, 'rating', (int) $row['n'], (int) $row['age']);
            $add($key, 'comment', (int) $row['c'], (int) $row['age']);
        }
    }
    // F: favourites (destinations are saved as 'destination'; map them to their category)
    if ($tableExists('favorites')) {
        $destinationCategory = [];
        if ($result = $conn->query('SELECT destination_id, category FROM destination')) {
            foreach ($result->fetch_all(MYSQLI_ASSOC) as $row) $destinationCategory[(int) $row['destination_id']] = (string) $row['category'];
        }
        foreach ($each('SELECT item_type, item_id, DATEDIFF(CURDATE(), DATE(created_at)) age, COUNT(*) n FROM favorites WHERE created_at >= ? GROUP BY item_type, item_id, age') as $row) {
            $type = $row['item_type'] === 'destination' ? ($destinationCategory[(int) $row['item_id']] ?? 'destination') : $row['item_type'];
            $add($type . '-' . (int) $row['item_id'], 'favorite', (int) $row['n'], (int) $row['age']);
        }
    }
    // SH: shares (share buttons are logged as an intent action)
    if ($tableExists('user_activity_log')) {
        foreach ($each("SELECT item_type, item_id, DATEDIFF(CURDATE(), DATE(activity_date)) age, COUNT(*) n FROM user_activity_log
                WHERE item_id IS NOT NULL AND item_type IS NOT NULL AND activity_date >= ? AND metadata LIKE '%\"intent\":\"share\"%'
                GROUP BY item_type, item_id, age") as $row) {
            $add($row['item_type'] . '-' . (int) $row['item_id'], 'share', (int) $row['n'], (int) $row['age']);
        }
    }
    // S: searches matched to listing names
    if ($tableExists('search_log')) {
        $names = [];
        foreach ($items as $item) $names[$item['type'] . '-' . (int) $item['id']] = kt_engagement_words((string) ($item['name'] ?? ''));
        foreach ($each('SELECT LOWER(TRIM(query)) q, DATEDIFF(CURDATE(), DATE(searched_at)) age, COUNT(*) n FROM search_log WHERE searched_at >= ? GROUP BY q, age') as $row) {
            $queryWords = kt_engagement_words((string) $row['q']);
            foreach ($names as $key => $nameWords) {
                if (kt_engagement_search_matches($queryWords, $nameWords)) $add($key, 'search', (int) $row['n'], (int) $row['age']);
            }
        }
    }
    foreach ($scores as &$score) $score['score'] = round($score['score'], 2);
    unset($score);
    return $scores;
}

/** "120 views · 3 searches · 4 ratings" from a counts array (zeros left out). */
function kt_engagement_counts_text(array $counts): string
{
    $parts = [];
    foreach (KT_ENGAGEMENT_LABELS as $kind => [$one, $many]) {
        $n = (int) ($counts[$kind] ?? 0);
        if ($n > 0) $parts[] = number_format($n) . ' ' . ($n === 1 ? $one : $many);
    }
    return $parts ? implode(' · ', $parts) : 'no interactions';
}
