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
<title>Team Record Book</title>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$userFilter  = $_GET['user']  ?? 'all'; // 'all', 'shady', 'CPU'
$phaseFilter = $_GET['phase'] ?? 'all'; // 'all', 'reg', 'po'

require 'navbar.php';

function buildTeamRecordUrl($user, $phase) {
    return "teamRecords.php?user=" . urlencode($user) . "&phase=" . urlencode($phase);
}

// Build WHERE conditions for Team-level queries (t1 = team, t2 = opponent)
$teamConds  = [];
$teamParams = [];

if ($userFilter === 'shady' || $userFilter === 'CPU') {
    $teamConds[]          = "t1.team_user = :user";
    $teamParams[':user']  = $userFilter;
}

if ($phaseFilter === 'reg') {
    $teamConds[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($phaseFilter === 'po') {
    $teamConds[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
}

$teamWhereSql = !empty($teamConds) ? "WHERE " . implode(" AND ", $teamConds) : "";

// Build WHERE conditions for Combined Game queries (phase only)
$gameConds = [];
if ($phaseFilter === 'reg') {
    $gameConds[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($phaseFilter === 'po') {
    $gameConds[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
}
$gameWhereSql = !empty($gameConds) ? "WHERE " . implode(" AND ", $gameConds) : "";

/**
 * Fetches the #1 Team record (including all ties) for Single-Game or Single-Season.
 */
function getTopTeamRecord($conn, $exprSql, $scope, $whereSql, $params, $dir = 'DESC') {
    if ($scope === 'game') {
        $sql = "SELECT 
                    tm1.Team_ID, tm1.Short AS team_short,
                    tm2.Abbr AS opp_abbr, t1.home_away,
                    g.game_id, g.season, g.week,
                    ($exprSql) AS val
                FROM team_statline t1
                INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
                INNER JOIN game g ON t1.game_id = g.game_id
                INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
                INNER JOIN team tm2 ON t2.team_id = tm2.Team_ID
                $whereSql
                ORDER BY val $dir, g.game_id ASC
                LIMIT 25";
    } else { // 'season'
        $sql = "SELECT 
                    tm1.Team_ID, tm1.Short AS team_short,
                    g.season,
                    SUM($exprSql) AS val
                FROM team_statline t1
                INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
                INNER JOIN game g ON t1.game_id = g.game_id
                INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
                $whereSql
                GROUP BY tm1.Team_ID, tm1.Short, g.season
                ORDER BY val $dir, g.season ASC
                LIMIT 25";
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows) || ($dir === 'DESC' && (float)$rows[0]['val'] <= 0)) {
        return "—";
    }

    $topVal = (float)$rows[0]['val'];
    $formattedVal = number_format($topVal);

    $ties = [];
    foreach ($rows as $r) {
        if (abs((float)$r['val'] - $topVal) < 0.0001) {
            $seasonParam = "&season=" . urlencode($r['season']);
            $tUrl = "/api/teamPage.php?teamid=" . urlencode($r['Team_ID']) . $seasonParam;
            $teamLink = "<a class='leader' href='{$tUrl}'>" . htmlspecialchars($r['team_short']) . "</a>";

            if ($scope === 'game') {
                $oppPrefix = ($r['home_away'] === 'Away') ? '@' : 'vs';
                $gUrl = "/api/gamePage.php?gameid=" . urlencode($r['game_id']);
                $meta = "{$oppPrefix} {$r['opp_abbr']}, <a class='leader' href='{$gUrl}'>{$r['season']} {$r['week']}</a>";
            } else {
                $meta = "{$r['season']}";
            }

            $ties[] = "{$teamLink} <span style='font-size:0.85em; color:#555;'>({$meta})</span>";
        } else {
            break;
        }
    }

    $tieBadge = (count($ties) > 1) ? " <span style='font-size:0.8em; color:#1b5e20;'>(" . count($ties) . "-way tie)</span>" : "";
    return "<strong>{$formattedVal}</strong>{$tieBadge}<br>" . implode("<br>", $ties);
}

/**
 * Fetches the #1 Combined Game record (including all ties).
 */
function getTopCombinedGameRecord($conn, $exprSql, $whereSql, $dir = 'DESC') {
    $sql = "SELECT 
                g.game_id, g.season, g.week,
                tm1.Short AS away_short, t1.score AS away_score,
                tm2.Short AS home_short, t2.score AS home_score,
                ($exprSql) AS val
            FROM game g
            INNER JOIN team_statline t1 ON g.game_id = t1.game_id AND t1.home_away = 'Away'
            INNER JOIN team_statline t2 ON g.game_id = t2.game_id AND t2.home_away = 'Home'
            INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
            INNER JOIN team tm2 ON t2.team_id = tm2.Team_ID
            $whereSql
            ORDER BY val $dir, g.game_id ASC
            LIMIT 25";

    $rows = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows) || ($dir === 'DESC' && (float)$rows[0]['val'] <= 0)) {
        return "—";
    }

    $topVal = (float)$rows[0]['val'];
    $formattedVal = number_format($topVal);

    $ties = [];
    foreach ($rows as $r) {
        if (abs((float)$r['val'] - $topVal) < 0.0001) {
            $gUrl = "/api/gamePage.php?gameid=" . urlencode($r['game_id']);
            $matchup = htmlspecialchars("{$r['away_short']} {$r['away_score']} @ {$r['home_short']} {$r['home_score']}");
            $ties[] = "<a class='leader' href='{$gUrl}'>{$matchup}</a> <span style='font-size:0.85em; color:#555;'>({$r['season']} {$r['week']})</span>";
        } else {
            break;
        }
    }

    $tieBadge = (count($ties) > 1) ? " <span style='font-size:0.8em; color:#1b5e20;'>(" . count($ties) . "-way tie)</span>" : "";
    return "<strong>{$formattedVal}</strong>{$tieBadge}<br>" . implode("<br>", $ties);
}

$offenseStats = [
    ['label' => 'Points Scored',       'expr' => 't1.score',             'season' => true],
    ['label' => 'Total Yards',         'expr' => '(t1.rush + t1.pass)',  'season' => true],
    ['label' => 'Passing Yards',       'expr' => 't1.pass',              'season' => true],
    ['label' => 'Rushing Yards',       'expr' => 't1.rush',              'season' => true],
    ['label' => 'First Downs',         'expr' => 't1.firsts',            'season' => true],
    ['label' => '3rd Down Conversions','expr' => 't1.conv3',             'season' => true],
    ['label' => 'Red Zone TDs',        'expr' => 't1.rz_rd',             'season' => true],
];

$defenseStats = [
    ['label' => 'Sacks',                 'expr' => 't2.sacked',            'dir' => 'DESC', 'season' => true],
    ['label' => 'Takeaways',             'expr' => 't2.`to`',              'dir' => 'DESC', 'season' => true],
    ['label' => 'Fewest Points Allowed', 'expr' => 't2.score',             'dir' => 'ASC',  'season' => false],
    ['label' => 'Fewest Yards Allowed',  'expr' => '(t2.rush + t2.pass)',  'dir' => 'ASC',  'season' => false],
    ['label' => 'Most Penalties',        'expr' => 't1.penalties',         'dir' => 'DESC', 'season' => true],
    ['label' => 'Most Penalty Yards',    'expr' => 't1.pen_yds',           'dir' => 'DESC', 'season' => true],
];

$combinedStats = [
    ['label' => 'Highest Combined Score',    'expr' => '(t1.score + t2.score)',                    'dir' => 'DESC'],
    ['label' => 'Lowest Combined Score',     'expr' => '(t1.score + t2.score)',                    'dir' => 'ASC'],
    ['label' => 'Largest Margin of Victory', 'expr' => 'ABS(t1.score - t2.score)',                 'dir' => 'DESC'],
    ['label' => 'Most Combined Total Yards', 'expr' => '(t1.rush + t1.pass + t2.rush + t2.pass)',  'dir' => 'DESC'],
    ['label' => 'Most Combined Turnovers',   'expr' => '(t1.`to` + t2.`to`)',                      'dir' => 'DESC'],
];
?>

<h1>Team Record Book</h1>

<!-- Filter Controls -->
<div class="flex-row" style="margin-top: 10px; margin-bottom: 18px; flex-wrap: wrap; gap: 20px;">
    <div style="display:flex; align-items:center; gap:6px;">
        <strong>User:</strong>
        <a class="stat-tab <?php echo ($userFilter === 'all') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl('all', $phaseFilter); ?>">Both</a>
        <a class="stat-tab <?php echo ($userFilter === 'shady') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl('shady', $phaseFilter); ?>">shady</a>
        <a class="stat-tab <?php echo ($userFilter === 'CPU') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl('CPU', $phaseFilter); ?>">CPU</a>
    </div>

    <div style="display:flex; align-items:center; gap:6px; border-left: 2px solid #c8e6c9; padding-left: 16px;">
        <strong>Games:</strong>
        <a class="stat-tab <?php echo ($phaseFilter === 'all') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl($userFilter, 'all'); ?>">Both</a>
        <a class="stat-tab <?php echo ($phaseFilter === 'reg') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl($userFilter, 'reg'); ?>">Regular Season</a>
        <a class="stat-tab <?php echo ($phaseFilter === 'po') ? 'active' : ''; ?>" href="<?php echo buildTeamRecordUrl($userFilter, 'po'); ?>">Playoffs</a>
    </div>
</div>

<!-- 1. TEAM OFFENSE & SCORING -->
<div class="flex-row" style="margin-top: 22px; margin-bottom: 6px; justify-content: space-between; max-width: 1100px;">
    <h2 style="margin:0;">Team Offense &amp; Scoring Records</h2>
    <div style="font-size: 0.9rem;">
        <a class="leader" href="/api/allRecordsTeam.php">Full Team Game Stats →</a>
        &nbsp;|&nbsp;
        <a class="leader" href="/api/standings.php">League Standings →</a>
    </div>
</div>

<?php
echo '<table style="width: 100%; max-width: 1100px; margin-bottom: 16px;">';
echo '<thead><tr><th style="width: 26%;">Stat Category</th><th style="width: 37%;">Single-Game Record</th><th style="width: 37%;">Single-Season Record</th></tr></thead>';
echo '<tbody>';
foreach ($offenseStats as $st) {
    $gameCell   = getTopTeamRecord($conn, $st['expr'], 'game', $teamWhereSql, $teamParams, 'DESC');
    $seasonCell = $st['season'] ? getTopTeamRecord($conn, $st['expr'], 'season', $teamWhereSql, $teamParams, 'DESC') : '—';
    echo "<tr><td><strong>{$st['label']}</strong></td><td>{$gameCell}</td><td>{$seasonCell}</td></tr>";
}
echo '</tbody></table>';
?>

<!-- 2. TEAM DEFENSE & DISCIPLINE -->
<div class="flex-row" style="margin-top: 22px; margin-bottom: 6px; justify-content: space-between; max-width: 1100px;">
    <h2 style="margin:0;">Team Defense &amp; Discipline Records</h2>
    <div style="font-size: 0.9rem;">
        <a class="leader" href="/api/allRecordsTeam.php">Full Team Game Stats →</a>
    </div>
</div>

<?php
echo '<table style="width: 100%; max-width: 1100px; margin-bottom: 16px;">';
echo '<thead><tr><th style="width: 26%;">Stat Category</th><th style="width: 37%;">Single-Game Record</th><th style="width: 37%;">Single-Season Record</th></tr></thead>';
echo '<tbody>';
foreach ($defenseStats as $st) {
    $gameCell   = getTopTeamRecord($conn, $st['expr'], 'game', $teamWhereSql, $teamParams, $st['dir']);
    $seasonCell = $st['season'] ? getTopTeamRecord($conn, $st['expr'], 'season', $teamWhereSql, $teamParams, $st['dir']) : '—';
    echo "<tr><td><strong>{$st['label']}</strong></td><td>{$gameCell}</td><td>{$seasonCell}</td></tr>";
}
echo '</tbody></table>';
?>

<!-- 3. COMBINED GAME RECORDS -->
<div class="flex-row" style="margin-top: 22px; margin-bottom: 6px; justify-content: space-between; max-width: 1100px;">
    <h2 style="margin:0;">Combined Game Records</h2>
    <div style="font-size: 0.9rem;">
        <a class="leader" href="/api/allRecordsGames.php">Full Combined Game Stats →</a>
    </div>
</div>

<?php
echo '<table style="width: 100%; max-width: 1100px; margin-bottom: 16px;">';
echo '<thead><tr><th style="width: 26%;">Record Category</th><th style="width: 74%;">All-Time Game Record</th></tr></thead>';
echo '<tbody>';
foreach ($combinedStats as $st) {
    $gameCell = getTopCombinedGameRecord($conn, $st['expr'], $gameWhereSql, $st['dir']);
    echo "<tr><td><strong>{$st['label']}</strong></td><td>{$gameCell}</td></tr>";
}
echo '</tbody></table>';
?>

<?php $conn = null; ?>
</body>
</html>
