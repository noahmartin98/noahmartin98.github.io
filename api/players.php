<!DOCTYPE html>
<html>
<head>

<!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="../mystyle.css">
	
<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="../myjavascript.js"></script>
</head>

<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$unitFilter = $_GET['unit'] ?? 'all'; // 'all', 'off', 'def'
$posFilter  = $_GET['pos']  ?? 'all'; // 'all' or specific Pos_Abbr like 'QB', 'WR', 'CB'

require 'navbar.php';

// Fetch all distinct positions that appear in statlines for the position dropdown
$allPositions = $conn->query("
    SELECT DISTINCT p.Pos_Abbr
    FROM pos p
    WHERE p.Pos_ID IN (
        SELECT Pos_ID FROM pass_statline
        UNION SELECT Pos_ID FROM rush_statline
        UNION SELECT Pos_ID FROM rec_statline
        UNION SELECT Pos_ID FROM def_statline
    )
    ORDER BY p.Pos_Abbr ASC
")->fetchAll(PDO::FETCH_COLUMN);

$offPositions = ['QB', 'RB', 'HB', 'FB', 'WR', 'TE', 'LT', 'LG', 'C', 'RG', 'RT', 'OL'];
$defPositions = ['DE', 'DT', 'NT', 'DL', 'OLB', 'ILB', 'MLB', 'LB', 'CB', 'FS', 'SS', 'DB', 'S'];
?>

<div class="flex-row" id="table-header-bar" style="flex-wrap: wrap; gap: 16px; align-items: center;">
    <h1>Player Directory</h1>

    <!-- Offense / Defense Unit Pills -->
    <div style="display:flex; gap:6px;">
        <a class="stat-tab <?php echo ($unitFilter === 'all') ? 'active' : ''; ?>" href="players.php?unit=all&pos=<?php echo urlencode($posFilter); ?>">All</a>
        <a class="stat-tab <?php echo ($unitFilter === 'off') ? 'active' : ''; ?>" href="players.php?unit=off&pos=all">Offense</a>
        <a class="stat-tab <?php echo ($unitFilter === 'def') ? 'active' : ''; ?>" href="players.php?unit=def&pos=all">Defense</a>
    </div>

    <!-- Position Dropdown -->
    <form method="get" action="players.php">
        <input type="hidden" name="unit" value="<?php echo htmlspecialchars($unitFilter); ?>">
        <select class="season-select" name="pos" onchange="this.form.submit()">
            <option value="all" <?php if ($posFilter === 'all') echo 'selected'; ?>>All Positions</option>
            <?php foreach ($allPositions as $abbr): ?>
                <option value="<?php echo htmlspecialchars($abbr); ?>" <?php if ($posFilter === $abbr) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($abbr); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<table id="leaders">
    <thead>
        <tr>
            <th>Player</th>
            <th>Pos</th>
            <th>Teams</th>
            <th>Years</th>
            <th>GP</th>
            <th>Overall</th>
            <th>Win%</th>
            <th>Playoffs</th>
            <th>SB Rings</th>
        </tr>
    </thead>
    <tbody>

<?php
// 1. Gather every player's appearances (Team_ID, Season, Pos_Abbr, and stat category counts)
$appearancesSql = "
    SELECT 
        s.Player_ID,
        pl.Player_Name,
        s.Team_ID,
        tm.Abbr AS team_abbr,
        g.Season,
        g.game_id,
        pos.Pos_Abbr,
        s.cat
    FROM (
        SELECT Player_ID, Team_ID, Pos_ID, Game_ID, 'pass' AS cat FROM pass_statline
        UNION ALL
        SELECT Player_ID, Team_ID, Pos_ID, Game_ID, 'rush' AS cat FROM rush_statline
        UNION ALL
        SELECT Player_ID, Team_ID, Pos_ID, Game_ID, 'rec'  AS cat FROM rec_statline
        UNION ALL
        SELECT Player_ID, Team_ID, Pos_ID, Game_ID, 'def'  AS cat FROM def_statline
    ) s
    INNER JOIN player pl ON s.Player_ID = pl.Player_ID
    INNER JOIN team tm   ON s.Team_ID   = tm.Team_ID
    INNER JOIN game g    ON s.Game_ID   = g.game_id
    INNER JOIN pos       ON s.Pos_ID    = pos.Pos_ID
    ORDER BY g.game_id ASC
";
$appRows = $conn->query($appearancesSql)->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch all team-season records (Overall, Playoffs, and Super Bowl wins) in one fast query
$teamSeasonSql = "
    SELECT 
        t1.team_id,
        g.Season,
        COUNT(*) AS gp,
        SUM(CASE WHEN t1.score > t2.score THEN 1 ELSE 0 END) AS w,
        SUM(CASE WHEN t1.score < t2.score THEN 1 ELSE 0 END) AS l,
        SUM(CASE WHEN t1.score = t2.score THEN 1 ELSE 0 END) AS t,
        SUM(CASE WHEN g.week IN ('WC','DIV','CC','SB') AND t1.score > t2.score THEN 1 ELSE 0 END) AS po_w,
        SUM(CASE WHEN g.week IN ('WC','DIV','CC','SB') AND t1.score < t2.score THEN 1 ELSE 0 END) AS po_l,
        MAX(CASE WHEN g.week = 'SB' AND t1.score > t2.score THEN 1 ELSE 0 END) AS won_sb
    FROM team_statline t1
    INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
    INNER JOIN game g ON t1.game_id = g.game_id
    GROUP BY t1.team_id, g.Season
";
$tsRows = $conn->query($teamSeasonSql)->fetchAll(PDO::FETCH_ASSOC);

$teamSeasonMap = [];
foreach ($tsRows as $ts) {
    $teamSeasonMap[$ts['team_id']][$ts['Season']] = $ts;
}

// 3. Aggregate career profile per player
$players = [];
foreach ($appRows as $r) {
    $pid = $r['Player_ID'];
    if (!isset($players[$pid])) {
        $players[$pid] = [
            'id'         => $pid,
            'name'       => $r['Player_Name'],
            'positions'  => [],
            'teams'      => [],
            'seasons'    => [],
            'team_stints'=> [], // ["Team_ID-Season" => true]
            'cat_counts' => ['pass' => 0, 'rush' => 0, 'rec' => 0, 'def' => 0],
        ];
    }
    $players[$pid]['positions'][$r['Pos_Abbr']] = true;
    $players[$pid]['teams'][$r['team_abbr']]    = true;
    $players[$pid]['seasons'][$r['Season']]     = true;
    $players[$pid]['team_stints']["{$r['Team_ID']}-{$r['Season']}"] = [$r['Team_ID'], $r['Season']];
    $players[$pid]['cat_counts'][$r['cat']]++;
}

$catToPage = [
    'pass' => 'playerPagePass.php',
    'rush' => 'playerPageRush.php',
    'rec'  => 'playerPageRec.php',
    'def'  => 'playerPageDef.php',
];

foreach ($players as $p) {
    $posList = array_keys($p['positions']);

    // Apply Position filter
    if ($posFilter !== 'all' && !in_array($posFilter, $posList, true)) {
        continue;
    }

    // Apply Offense / Defense unit filter
    if ($unitFilter === 'off' && empty(array_intersect($posList, $offPositions))) {
        continue;
    }
    if ($unitFilter === 'def' && empty(array_intersect($posList, $defPositions))) {
        continue;
    }

    // Determine primary stat page based on highest appearance count
    arsort($p['cat_counts']);
    $primaryCat  = array_key_first($p['cat_counts']);
    $playerPage  = $catToPage[$primaryCat] ?? 'playerPagePass.php';
    $playerUrl   = "/api/{$playerPage}?playerid=" . urlencode($p['id']);

    // Format years active (e.g. "2014–2018" or "2015")
    $yrs = array_keys($p['seasons']);
    sort($yrs);
    $yearsStr = (count($yrs) > 1) ? reset($yrs) . "–" . end($yrs) : (string)reset($yrs);

    // Sum GP, Overall Record, Playoff Record, and SB Rings across all team-seasons played
    $gp = 0; $w = 0; $l = 0; $t = 0; $poW = 0; $poL = 0; $rings = 0;
    foreach ($p['team_stints'] as $stint) {
        list($tid, $yr) = $stint;
        if (isset($teamSeasonMap[$tid][$yr])) {
            $ts     = $teamSeasonMap[$tid][$yr];
            $gp    += (int)$ts['gp'];
            $w     += (int)$ts['w'];
            $l     += (int)$ts['l'];
            $t     += (int)$ts['t'];
            $poW   += (int)$ts['po_w'];
            $poL   += (int)$ts['po_l'];
            $rings += (int)$ts['won_sb'];
        }
    }

    $winPct   = ($gp > 0) ? ($w + 0.5 * $t) / $gp : 0;
    $winOrder = $winPct + (($w - $l) * 0.0001);
    $recStr   = "{$w}-{$l}" . ($t > 0 ? "-{$t}" : "");

    $poGames  = $poW + $poL;
    $poStr    = ($poGames > 0) ? "{$poW}-{$poL}" : "—";
    $poOrder  = ($poGames > 0) ? (($poW / $poGames) + (($poW - $poL) * 0.0001)) : -1;

    echo "<tr>";
    echo "<td class='link'><a class='leader' href='{$playerUrl}'>" . htmlspecialchars($p['name']) . "</a></td>";
    echo "<td>" . htmlspecialchars(implode(', ', $posList)) . "</td>";
    echo "<td>" . htmlspecialchars(implode(', ', array_keys($p['teams']))) . "</td>";
    echo "<td>{$yearsStr}</td>";
    echo "<td>{$gp}</td>";
    echo "<td data-order='{$winOrder}'>{$recStr}</td>";
    echo "<td>" . sprintf('%.3f', $winPct) . "</td>";
    echo "<td data-order='{$poOrder}'>{$poStr}</td>";
    echo "<td>" . ($rings > 0 ? $rings : '0') . "</td>";
    echo "</tr>";
}

$conn = null;
?>
    </tbody>
</table>

</body>
</html>
