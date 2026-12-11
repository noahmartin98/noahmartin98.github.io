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
<title>League Standings</title>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$allSeasons = getSeasons($conn, 'game');
$defaultSeason = !empty($allSeasons) ? end($allSeasons) : 'Total';

$season = $_GET['season'] ?? $defaultSeason;
$scope  = $_GET['scope']  ?? 'all'; // 'all' = Overall (default), 'po' = Playoffs Only, 'reg' = Regular Season Only

require 'navbar.php';

// Build toggle URLs preserving the currently selected season
$allUrl = "standings.php?season=" . urlencode($season) . "&scope=all";
$poUrl  = "standings.php?season=" . urlencode($season) . "&scope=po";
$regUrl = "standings.php?season=" . urlencode($season) . "&scope=reg";
?>

<div class="flex-row" id="table-header-bar">
    <h1>League Standings</h1>

    <form method="get" action="standings.php">
        <input type="hidden" name="scope" value="<?php echo htmlspecialchars($scope); ?>">
        <select class="season-select" name="season" onchange="this.form.submit()">
            <option value="Total" <?php if ($season === 'Total') echo 'selected'; ?>>All Seasons</option>
            <?php foreach ($allSeasons as $yr): ?>
                <option value="<?php echo $yr; ?>" <?php if ($season == $yr) echo 'selected'; ?>>
                    <?php echo $yr; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <div style="display:flex; gap:6px;">
        <a class="stat-tab <?php echo ($scope === 'all') ? 'active' : ''; ?>" href="<?php echo $allUrl; ?>">Overall</a>
        <a class="stat-tab <?php echo ($scope === 'po') ? 'active' : ''; ?>" href="<?php echo $poUrl; ?>">Playoffs Only</a>
        <a class="stat-tab <?php echo ($scope === 'reg') ? 'active' : ''; ?>" href="<?php echo $regUrl; ?>">Regular Season Only</a>
    </div>
</div>

<table id="leaders">
    <thead>
        <tr>
            <th>Rank</th>
            <th>Team</th>
            <th>GP</th>
            <th>W</th>
            <th>L</th>
            <th>T</th>
            <th>Win%</th>
            <th>PF</th>
            <th>PA</th>
            <th>Diff</th>
            <th>Home</th>
            <th>Away</th>
            <th>as shady</th>
        </tr>
    </thead>
    <tbody>

<?php
$conditions = [];
$params = [];

if ($season !== 'Total') {
    $conditions[] = "g.season = :season";
    $params[':season'] = $season;
}

if ($scope === 'reg') {
    $conditions[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($scope === 'po') {
    $conditions[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
}

$whereSql = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Self-join team_statline (t1 = team, t2 = opponent in same game)
$sql = "SELECT 
            tm.Team_ID,
            tm.Team_Name,
            tm.Abbr,
            SUM(CASE WHEN t1.score > t2.score THEN 1 ELSE 0 END) AS wins,
            SUM(CASE WHEN t1.score < t2.score THEN 1 ELSE 0 END) AS losses,
            SUM(CASE WHEN t1.score = t2.score THEN 1 ELSE 0 END) AS ties,
            SUM(t1.score) AS pf,
            SUM(t2.score) AS pa,
            SUM(CASE WHEN t1.home_away = 'Home' AND t1.score > t2.score THEN 1 ELSE 0 END) AS home_w,
            SUM(CASE WHEN t1.home_away = 'Home' AND t1.score < t2.score THEN 1 ELSE 0 END) AS home_l,
            SUM(CASE WHEN t1.home_away = 'Home' AND t1.score = t2.score THEN 1 ELSE 0 END) AS home_t,
            SUM(CASE WHEN t1.home_away = 'Away' AND t1.score > t2.score THEN 1 ELSE 0 END) AS away_w,
            SUM(CASE WHEN t1.home_away = 'Away' AND t1.score < t2.score THEN 1 ELSE 0 END) AS away_l,
            SUM(CASE WHEN t1.home_away = 'Away' AND t1.score = t2.score THEN 1 ELSE 0 END) AS away_t,
            SUM(CASE WHEN t1.team_user <> 'CPU' AND t1.score > t2.score THEN 1 ELSE 0 END) AS user_w,
            SUM(CASE WHEN t1.team_user <> 'CPU' AND t1.score < t2.score THEN 1 ELSE 0 END) AS user_l,
            SUM(CASE WHEN t1.team_user <> 'CPU' AND t1.score = t2.score THEN 1 ELSE 0 END) AS user_t
        FROM team_statline t1
        INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
        INNER JOIN game g ON t1.game_id = g.game_id
        INNER JOIN team tm ON t1.team_id = tm.Team_ID
        $whereSql
        GROUP BY tm.Team_ID, tm.Team_Name, tm.Abbr";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Compute Win% and Point Differential in PHP, then sort by Win% DESC, Diff DESC, PF DESC
foreach ($rows as &$r) {
    $r['gp']      = $r['wins'] + $r['losses'] + $r['ties'];
    $r['win_pct'] = ($r['gp'] > 0) ? ($r['wins'] + 0.5 * $r['ties']) / $r['gp'] : 0;
    $r['diff']    = $r['pf'] - $r['pa'];
}
unset($r);

usort($rows, function($a, $b) {
    if (abs($b['win_pct'] - $a['win_pct']) > 0.00001) {
        return ($b['win_pct'] > $a['win_pct']) ? 1 : -1;
    }
    if ($b['diff'] !== $a['diff']) {
        return $b['diff'] - $a['diff'];
    }
    return $b['pf'] - $a['pf'];
});

$rank = 1;
foreach ($rows as $r) {
    $teamUrl = "/api/teamPage.php?teamid=" . urlencode($r['Team_ID']) . (($season !== 'Total') ? "&season=" . urlencode($season) : "");
    $diffFormatted = ($r['diff'] > 0) ? "+" . $r['diff'] : $r['diff'];

    // Home sort score
    $homeGames = $r['home_w'] + $r['home_l'] + $r['home_t'];
    if ($homeGames > 0) {
        $homeRec   = "{$r['home_w']}-{$r['home_l']}" . ($r['home_t'] > 0 ? "-{$r['home_t']}" : "");
        $homeOrder = (($r['home_w'] + 0.5 * $r['home_t']) / $homeGames) + (($r['home_w'] - $r['home_l']) * 0.0001);
    } else {
        $homeRec   = "—";
        $homeOrder = -1;
    }

    // Away sort score
    $awayGames = $r['away_w'] + $r['away_l'] + $r['away_t'];
    if ($awayGames > 0) {
        $awayRec   = "{$r['away_w']}-{$r['away_l']}" . ($r['away_t'] > 0 ? "-{$r['away_t']}" : "");
        $awayOrder = (($r['away_w'] + 0.5 * $r['away_t']) / $awayGames) + (($r['away_w'] - $r['away_l']) * 0.0001);
    } else {
        $awayRec   = "—";
        $awayOrder = -1;
    }

    // "as shady" sort score
    $userGames = $r['user_w'] + $r['user_l'] + $r['user_t'];
    if ($userGames > 0) {
        $userRec   = "{$r['user_w']}-{$r['user_l']}" . ($r['user_t'] > 0 ? "-{$r['user_t']}" : "");
        $userOrder = (($r['user_w'] + 0.5 * $r['user_t']) / $userGames) + (($r['user_w'] - $r['user_l']) * 0.0001);
    } else {
        $userRec   = "—";
        $userOrder = -1;
    }

    echo "<tr>";
    echo "<td>{$rank}</td>";
    echo "<td class='link'><a class='leader' href='{$teamUrl}'>" . htmlspecialchars($r['Team_Name']) . "</a></td>";
    echo "<td>{$r['gp']}</td>";
    echo "<td>{$r['wins']}</td>";
    echo "<td>{$r['losses']}</td>";
    echo "<td>{$r['ties']}</td>";
    echo "<td>" . sprintf('%.3f', $r['win_pct']) . "</td>";
    echo "<td>{$r['pf']}</td>";
    echo "<td>{$r['pa']}</td>";
    echo "<td>{$diffFormatted}</td>";
    echo "<td data-order='{$homeOrder}'>{$homeRec}</td>";
    echo "<td data-order='{$awayOrder}'>{$awayRec}</td>";
    echo "<td data-order='{$userOrder}'>{$userRec}</td>";
    echo "</tr>";
    $rank++;
}

$conn = null;
?>
    </tbody>
</table>

</body>
</html>
