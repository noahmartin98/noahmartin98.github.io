<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">

    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <!-- jQuery + DataTables JS -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    
    <script src="../myjavascript.js"></script>

    <title>Franchise Scorigami</title>
    <style>
        .scorigami-scroll {
            width: 100%;
            overflow-x: auto;
            margin-top: 14px;
            margin-bottom: 24px;
            border: 1px solid #c8e6c9;
            border-radius: 8px;
            background: #fff;
            padding: 10px;
        }
        table.scorigami-grid {
            border-collapse: collapse;
            font-size: 0.72rem;
            width: auto;
            margin: 0;
        }
        table.scorigami-grid th,
        table.scorigami-grid td {
            width: 24px;
            min-width: 24px;
            height: 22px;
            padding: 0;
            text-align: center;
            border: 1px solid #e0e0e0;
        }
        table.scorigami-grid th {
            background-color: #1b5e20;
            color: #ffffff;
            font-weight: bold;
            position: sticky;
        }
        table.scorigami-grid th.row-hdr {
            left: 0;
            z-index: 2;
        }
        table.scorigami-grid tbody td.sc-impossible {
            background-color: #263238 !important;
            border-color: #37474f !important;
        }
        table.scorigami-grid tbody td.sc-empty {
            background-color: #fafafa !important;
        }
        table.scorigami-grid tbody td.sc-1 {
            background-color: #ffd54f !important; /* Gold: 1 game (Scorigami!) */
            color: #1b5e20 !important;
            font-weight: bold;
            cursor: pointer;
        }
        table.scorigami-grid tbody td.sc-2-3 {
            background-color: #a5d6a7 !important; /* Soft Mint: 2–3 games */
            color: #0d3b12 !important;
            font-weight: bold;
            cursor: pointer;
        }
        table.scorigami-grid tbody td.sc-4-6 {
            background-color: #4caf50 !important; /* Medium Green: 4–6 games */
            color: #ffffff !important;
            font-weight: bold;
            cursor: pointer;
        }
        table.scorigami-grid tbody td.sc-7-9 {
            background-color: #04AA6D !important; /* Vibrant Emerald: 7–9 games */
            color: #ffffff !important;
            font-weight: bold;
            cursor: pointer;
        }
        table.scorigami-grid tbody td.sc-10plus {
            background-color: #1b5e20 !important; /* Deep Forest Green: 10+ games */
            color: #ffd54f !important;            /* Gold text so high counts pop */
            font-weight: bold;
            cursor: pointer;
        }
        td.sc-active {
            outline: 3px solid #d32f2f;
            z-index: 3;
            position: relative;
        }
        .legend-row {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 8px;
            font-size: 0.85rem;
        }
        .legend-box {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 1px solid #ccc;
            vertical-align: middle;
            margin-right: 4px;
            border-radius: 3px;
        }
        table.scorigami-grid tbody td[data-tip] {
            position: relative;
        }
        
        table.scorigami-grid tbody td[data-tip]:hover::after {
            content: attr(data-tip);
            position: absolute;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            background-color: #1b5e20;
            color: #ffffff;
            border: 1px solid #ffd54f;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 0.78rem;
            font-weight: normal;
            line-height: 1.4;
            white-space: pre; /* Respects \n line breaks without wrapping any line early */
            width: max-content;
            z-index: 9999;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.25);
            pointer-events: none;
        }
    </style>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$phase = $_GET['phase'] ?? 'all'; // 'all', 'po', 'reg'
$selScore = $_GET['score'] ?? ''; // Optional filter when clicking a grid cell (e.g. "24-17")

require 'navbar.php';

$whereSql = "";
if ($phase === 'reg') {
    $whereSql = "WHERE g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($phase === 'po') {
    $whereSql = "WHERE g.week IN ('WC', 'DIV', 'CC', 'SB')";
}

// Fetch all completed games ordered chronologically by game_id
$sql = "SELECT 
            g.game_id, g.season, g.week, g.game_date, g.ot,
            tm1.Short AS away_short, t1.score AS away_score,
            tm2.Short AS home_short, t2.score AS home_score
        FROM game g
        INNER JOIN team_statline t1 ON g.game_id = t1.game_id AND t1.home_away = 'Away'
        INNER JOIN team_statline t2 ON g.game_id = t2.game_id AND t2.home_away = 'Home'
        INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
        INNER JOIN team tm2 ON t2.team_id = tm2.Team_ID
        $whereSql
        ORDER BY g.game_id ASC";

$games = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$matrix = [];       // [$loserScore][$winnerScore] => array of games
$uniqueScores = []; // ["24-17" => ['w' => 24, 'l' => 17, 'games' => [...]]]
$maxW = 45;
$maxL = 35;

foreach ($games as $g) {
    $aScore = (int)$g['away_score'];
    $hScore = (int)$g['home_score'];
    $awayShort = trim($g['away_short']);
    $homeShort = trim($g['home_short']);

    if ($aScore >= $hScore) {
        $wScore = $aScore;
        $lScore = $hScore;
        $matchup = "{$awayShort} {$aScore}, {$homeShort} {$hScore}";
    } else {
        $wScore = $hScore;
        $lScore = $aScore;
        $matchup = "{$homeShort} {$hScore}, {$awayShort} {$aScore}";
    }

    if ($wScore > $maxW) $maxW = $wScore;
    if ($lScore > $maxL) $maxL = $lScore;

    $key = "{$wScore}-{$lScore}";
    $g['matchup_str'] = $matchup;

    $matrix[$lScore][$wScore][] = $g;

    if (!isset($uniqueScores[$key])) {
        $uniqueScores[$key] = [
            'key'   => $key,
            'w'     => $wScore,
            'l'     => $lScore,
            'games' => []
        ];
    }
    $uniqueScores[$key]['games'][] = $g;
}

// Sort unique scores newest-first by when they first occurred
$recentScorigamis = array_reverse($uniqueScores);

$allUrl = "scorigami.php?phase=all";
$poUrl  = "scorigami.php?phase=po";
$regUrl = "scorigami.php?phase=reg";
?>

<div class="flex-row" id="table-header-bar" style="flex-wrap: wrap; gap: 16px;">
    <h1>Franchise Scorigami</h1>

    <div style="display:flex; gap:6px;">
        <a class="stat-tab <?php echo ($phase === 'all') ? 'active' : ''; ?>" href="<?php echo $allUrl; ?>">Overall</a>
        <a class="stat-tab <?php echo ($phase === 'po') ? 'active' : ''; ?>" href="<?php echo $poUrl; ?>">Playoffs Only</a>
        <a class="stat-tab <?php echo ($phase === 'reg') ? 'active' : ''; ?>" href="<?php echo $regUrl; ?>">Regular Season Only</a>
    </div>

    <div style="font-size: 0.95rem;">
        <strong><?php echo count($uniqueScores); ?></strong> Unique Scores across <strong><?php echo count($games); ?></strong> Games
    </div>
</div>

<!-- Color Legend -->
<div class="legend-row">
    <span><span class="legend-box" style="background:#ffd54f;"></span> 1 Game (Scorigami!)</span>
    <span><span class="legend-box" style="background:#a5d6a7;"></span> 2–3</span>
    <span><span class="legend-box" style="background:#4caf50;"></span> 4–6</span>
    <span><span class="legend-box" style="background:#04AA6D;"></span> 7–9</span>
    <span><span class="legend-box" style="background:#1b5e20;"></span> 10+</span>
    <span><span class="legend-box" style="background:#263238;"></span> Impossible</span>
    <span style="color:#555;"><em>(Click any colored square to filter the game log below)</em></span>
</div>

<!-- Scorigami Matrix Grid -->
<div class="scorigami-scroll">
    <?php
    echo '<table class="scorigami-grid">';
    echo '<thead><tr><th class="row-hdr" title="Loser Pts (Rows) vs Winner Pts (Cols)">L \ W</th>';
    for ($w = 0; $w <= $maxW; $w++) {
        echo "<th>{$w}</th>";
    }
    echo '</tr></thead><tbody>';

    for ($l = 0; $l <= $maxL; $l++) {
        echo "<tr><th class='row-hdr'>{$l}</th>";
        for ($w = 0; $w <= $maxW; $w++) {
            if ($l > $w || ($l === $w && $l === 1)) {
                echo "<td class='sc-impossible'></td>";
            } else {
                $cellGames = $matrix[$l][$w] ?? [];
                $cnt = count($cellGames);
                $scoreKey = "{$w}-{$l}";

                if ($cnt === 0) {
                    echo "<td class='sc-empty' title='{$w}–{$l}: Never happened'></td>";
                } else {
                    if ($cnt === 1) {
                        $cls = 'sc-1';
                    } elseif ($cnt <= 3) {
                        $cls = 'sc-2-3';
                    } elseif ($cnt <= 6) {
                        $cls = 'sc-4-6';
                    } elseif ($cnt <= 9) {
                        $cls = 'sc-7-9';
                    } else {
                        $cls = 'sc-10plus';
                    }
                    if ($selScore === $scoreKey) $cls .= ' sc-active';

                    $firstG = $cellGames[0];
                    $tip = "{$w}–{$l} ({$cnt}x)\nFirst: {$firstG['matchup_str']}\n{$firstG['season']} {$firstG['week']} ({$firstG['game_date']})";
                    $clickUrl = "scorigami.php?phase=" . urlencode($phase) . "&score=" . urlencode($scoreKey) . "#scorigami-log";
                    
                    echo "<td class='{$cls}' data-tip='" . htmlspecialchars($tip, ENT_QUOTES) . "' onclick=\"window.location.href='{$clickUrl}'\">{$cnt}</td>";
                }
            }
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    ?>
</div>

<!-- Scorigami Log Table -->
<div id="scorigami-log" class="flex-row" style="justify-content: space-between; max-width: 1100px; margin-bottom: 8px;">
    <h2 style="margin:0;">
        <?php echo $selScore ? "All Games Ending in " . htmlspecialchars(str_replace('-', '–', $selScore)) : "All Scorigamis (Newest First)"; ?>
    </h2>
    <?php if ($selScore): ?>
        <a class="leader" href="scorigami.php?phase=<?php echo urlencode($phase); ?>#scorigami-log">← Back to All Unique Scores</a>
    <?php endif; ?>
</div>

<?php
if ($selScore && isset($uniqueScores[$selScore])) {
    // MODE 1: A specific score tile was clicked — list EVERY game with that final score
    $matchedGames = array_reverse($uniqueScores[$selScore]['games']); // Newest first

    echo '<table style="width: 100%; max-width: 1100px; margin-bottom: 24px;">';
    echo '<thead><tr><th>#</th><th>Season</th><th>Week</th><th>Date</th><th>OT</th><th>Matchup</th><th>Box Score</th></tr></thead>';
    echo '<tbody>';

    $idx = count($matchedGames);
    foreach ($matchedGames as $g) {
        $gUrl = "/api/gamePage.php?gameid={$g['game_id']}";
        $label = ($idx === 1) ? "1 (Scorigami!)" : $idx;

        echo "<tr>";
        echo "<td><strong>{$label}</strong></td>";
        echo "<td>{$g['season']}</td>";
        echo "<td>{$g['week']}</td>";
        echo "<td>{$g['game_date']}</td>";
        echo "<td>{$g['ot']}</td>";
        echo "<td>" . htmlspecialchars($g['matchup_str']) . "</td>";
        echo "<td class='link'><a class='leader' href='{$gUrl}'>Box Score</a></td>";
        echo "</tr>";
        $idx--;
    }

    echo '</tbody></table>';
} else {
    // MODE 2: Default view — list all unique scores (newest first)
    echo '<table style="width: 100%; max-width: 1100px; margin-bottom: 24px;">';
    echo '<thead><tr><th>Score</th><th>Count</th><th>First Happened</th><th>Date</th><th>First Matchup</th><th>Latest Matchup</th></tr></thead>';
    echo '<tbody>';

    foreach ($recentScorigamis as $item) {
        $cnt = count($item['games']);
        $first = $item['games'][0];
        $last  = end($item['games']);

        $scoreDisplay = str_replace('-', '–', $item['key']);
        $firstUrl = "/api/gamePage.php?gameid={$first['game_id']}";
        $lastUrl  = "/api/gamePage.php?gameid={$last['game_id']}";
        $filterUrl = "scorigami.php?phase=" . urlencode($phase) . "&score=" . urlencode($item['key']) . "#scorigami-log";

        echo "<tr>";
        echo "<td class='link'><a class='leader' href='{$filterUrl}'><strong>{$scoreDisplay}</strong></a></td>";
        echo "<td>{$cnt}</td>";
        echo "<td class='link'><a class='leader' href='{$firstUrl}'>{$first['season']} {$first['week']}</a></td>";
        echo "<td>{$first['game_date']}</td>";
        echo "<td class='link'><a class='leader' href='{$firstUrl}'>" . htmlspecialchars($first['matchup_str']) . "</a></td>";
        echo "<td class='link'>" . ($cnt > 1 ? "<a class='leader' href='{$lastUrl}'>" . htmlspecialchars($last['matchup_str']) . " ({$last['season']} {$last['week']}, {$last['game_date']})</a>" : "—") . "</td>";
        echo "</tr>";
    }

    echo '</tbody></table>';
}

$conn = null;
?>
</body>
</html>
