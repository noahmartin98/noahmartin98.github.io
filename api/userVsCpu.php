<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>shady vs CPU Stats</title>
    <style>
        .vs-banner {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            gap: 20px;
            background: #e8f5e9;
            border: 2px solid #04AA6D;
            border-radius: 10px;
            padding: 16px 24px;
            max-width: 1100px;
            margin-top: 14px;
            margin-bottom: 20px;
            text-align: center;
        }
        .vs-banner h2 {
            margin: 0 0 4px 0;
            color: #1b5e20;
        }
        .vs-center {
            font-size: 1.1rem;
            font-weight: bold;
            color: #04AA6D;
        }
        .vs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 20px;
            max-width: 1150px;
            margin-bottom: 22px;
        }
        .vs-card {
            background: #fff;
            border: 1px solid #c8e6c9;
            border-radius: 8px;
            padding: 12px 14px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        }
        .vs-card h3 {
            margin: 0 0 8px 0;
            color: #1b5e20;
            border-bottom: 2px solid #04AA6D;
            padding-bottom: 4px;
        }
        .vs-card table {
            width: 100%;
            margin: 0;
        }
        .vs-card th, .vs-card td {
            text-align: center;
        }
        .vs-card td:first-child, .vs-card th:first-child {
            text-align: left;
        }
        .vs-edge {
            background-color: #e8f5e9;
            font-weight: bold;
            color: #1b5e20;
        }
    </style>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$allSeasons = getSeasons($conn, 'game');
$allDiffs   = $conn->query("SELECT DISTINCT difficulty FROM game WHERE difficulty IS NOT NULL AND difficulty <> '' ORDER BY difficulty ASC")->fetchAll(PDO::FETCH_COLUMN);

$season = $_GET['season'] ?? 'Total';
$diff   = $_GET['diff']   ?? 'all';
$phase  = $_GET['phase']  ?? 'all'; // 'all' = Overall, 'po' = Playoffs Only, 'reg' = Regular Season Only

require 'navbar.php';

// Build dynamic WHERE filters for head-to-head games (shady vs CPU)
$conditions = ["t1.team_user = 'shady'", "t2.team_user = 'CPU'"];
$params     = [];

if ($season !== 'Total') {
    $conditions[]      = "g.season = :season";
    $params[':season'] = $season;
}
if ($diff !== 'all') {
    $conditions[]    = "g.difficulty = :diff";
    $params[':diff'] = $diff;
}
if ($phase === 'reg') {
    $conditions[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($phase === 'po') {
    $conditions[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
}

$whereSql = "WHERE " . implode(" AND ", $conditions);

// 1. Aggregate team_statline for shady (t1) and CPU (t2) across all matching games
$teamSql = "SELECT
                COUNT(*) AS gp,
                -- Record
                SUM(CASE WHEN t1.score > t2.score THEN 1 ELSE 0 END) AS u_w,
                SUM(CASE WHEN t1.score < t2.score THEN 1 ELSE 0 END) AS u_l,
                SUM(CASE WHEN t1.score = t2.score THEN 1 ELSE 0 END) AS ties,
                -- Score & Yards
                SUM(t1.score) AS u_score, SUM(t2.score) AS c_score,
                SUM(t1.rush + t1.pass) AS u_tot_yds, SUM(t2.rush + t2.pass) AS c_tot_yds,
                SUM(t1.rush) AS u_rush_yds, SUM(t2.rush) AS c_rush_yds,
                SUM(t1.pass) AS u_net_pass, SUM(t2.pass) AS c_net_pass,
                SUM(t1.firsts) AS u_firsts, SUM(t2.firsts) AS c_firsts,
                SUM(t1.`to`) AS u_to, SUM(t2.`to`) AS c_to,
                -- Conversions
                SUM(t1.conv3) AS u_conv3, SUM(t1.att3) AS u_att3,
                SUM(t2.conv3) AS c_conv3, SUM(t2.att3) AS c_att3,
                SUM(t1.conv4) AS u_conv4, SUM(t1.att4) AS u_att4,
                SUM(t2.conv4) AS c_conv4, SUM(t2.att4) AS c_att4,
                SUM(t1.conv2) AS u_conv2, SUM(t1.att2) AS u_att2,
                SUM(t2.conv2) AS c_conv2, SUM(t2.att2) AS c_att2,
                -- Red Zone
                SUM(t1.rz_att) AS u_rz_att, SUM(t1.rz_rd) AS u_rz_td, SUM(t1.rz_fg) AS u_rz_fg,
                SUM(t2.rz_att) AS c_rz_att, SUM(t2.rz_rd) AS c_rz_td, SUM(t2.rz_fg) AS c_rz_fg,
                -- Penalties & Sacked
                SUM(t1.penalties) AS u_pen, SUM(t1.pen_yds) AS u_pen_yds,
                SUM(t2.penalties) AS c_pen, SUM(t2.pen_yds) AS c_pen_yds,
                SUM(t1.sacked) AS u_sacked, SUM(t2.sacked) AS c_sacked,
                -- Time of Possession (MM:SS converted to total seconds)
                SUM(CAST(SUBSTRING_INDEX(t1.top, ':', 1) AS UNSIGNED) * 60 + CAST(SUBSTRING_INDEX(t1.top, ':', -1) AS UNSIGNED)) AS u_top_sec,
                SUM(CAST(SUBSTRING_INDEX(t2.top, ':', 1) AS UNSIGNED) * 60 + CAST(SUBSTRING_INDEX(t2.top, ':', -1) AS UNSIGNED)) AS c_top_sec
            FROM game g
            INNER JOIN team_statline t1 ON g.game_id = t1.game_id
            INNER JOIN team_statline t2 ON g.game_id = t2.game_id AND t1.team_id <> t2.team_id
            $whereSql";

$stmt = $conn->prepare($teamSql);
$stmt->execute($params);
$ts = $stmt->fetch(PDO::FETCH_ASSOC);

// 2. Aggregate Passing (Comp, Att, Gross Yds, TD, INT) & Rushing (Att) from player statlines for those exact games
$passSql = "SELECT
                ts.team_user,
                SUM(ps.Comp) AS comp,
                SUM(ps.Att)  AS att,
                SUM(ps.Yds)  AS gross_yds,
                SUM(ps.TD)   AS td,
                SUM(ps.INTR) AS intr
            FROM pass_statline ps
            INNER JOIN team_statline ts ON ps.Game_ID = ts.game_id AND ps.Team_ID = ts.team_id
            INNER JOIN game g ON ps.Game_ID = g.game_id
            WHERE g.game_id IN (
                SELECT g2.game_id
                FROM game g2
                INNER JOIN team_statline t1 ON g2.game_id = t1.game_id
                INNER JOIN team_statline t2 ON g2.game_id = t2.game_id AND t1.team_id <> t2.team_id
                " . str_replace('g.', 'g2.', $whereSql) . "
            )
            GROUP BY ts.team_user";
$pStmt = $conn->prepare($passSql);
$pStmt->execute($params);
$pMap = [];
foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
    $pMap[$pr['team_user']] = $pr;
}

$rushSql = "SELECT
                ts.team_user,
                SUM(rs.Att) AS att,
                SUM(rs.TD)  AS td
            FROM rush_statline rs
            INNER JOIN team_statline ts ON rs.Game_ID = ts.game_id AND rs.Team_ID = ts.team_id
            INNER JOIN game g ON rs.Game_ID = g.game_id
            WHERE g.game_id IN (
                SELECT g2.game_id
                FROM game g2
                INNER JOIN team_statline t1 ON g2.game_id = t1.game_id
                INNER JOIN team_statline t2 ON g2.game_id = t2.game_id AND t1.team_id <> t2.team_id
                " . str_replace('g.', 'g2.', $whereSql) . "
            )
            GROUP BY ts.team_user";
$rStmt = $conn->prepare($rushSql);
$rStmt->execute($params);
$rMap = [];
foreach ($rStmt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
    $rMap[$rr['team_user']] = $rr;
}

function fmtTop($totalSec) {
    $totalSec = (int)round($totalSec);
    $mins = floor($totalSec / 60);
    $secs = $totalSec % 60;
    return sprintf('%d:%02d', $mins, $secs);
}

$gp = (int)($ts['gp'] ?? 0);

// Build normalized stat arrays for 'shady' and 'CPU'
function buildSideStats($prefix, $userKey, $ts, $pMap, $rMap, $gp) {
    $p = $pMap[$userKey] ?? ['comp' => 0, 'att' => 0, 'gross_yds' => 0, 'td' => 0, 'intr' => 0];
    $r = $rMap[$userKey] ?? ['att' => 0, 'td' => 0];

    $score     = (int)$ts["{$prefix}_score"];
    $totYds    = (int)$ts["{$prefix}_tot_yds"];
    $rushYds   = (int)$ts["{$prefix}_rush_yds"];
    $netPass   = (int)$ts["{$prefix}_net_pass"];
    $firsts    = (int)$ts["{$prefix}_firsts"];
    $tos       = (int)$ts["{$prefix}_to"];
    $sacked    = (int)$ts["{$prefix}_sacked"];
    $passAtt   = (int)$p['att'];
    $passComp  = (int)$p['comp'];
    $grossPass = (int)$p['gross_yds'];
    $passTd    = (int)$p['td'];
    $passInt   = (int)$p['intr'];
    $rushAtt   = (int)$r['att'];
    $rushTd    = (int)$r['td'];

    $dropbacks = $passAtt + $sacked;
    $totPlays  = $dropbacks + $rushAtt;

    $rzAtt     = (int)$ts["{$prefix}_rz_att"];
    $rzTd      = (int)$ts["{$prefix}_rz_td"];
    $rzFg      = (int)$ts["{$prefix}_rz_fg"];
    $rzEmpty   = max(0, $rzAtt - $rzTd - $rzFg);

    return [
        'score'      => $score,
        'score_pg'   => $gp > 0 ? $score / $gp : 0,
        'tot_yds'    => $totYds,
        'tot_pg'     => $gp > 0 ? $totYds / $gp : 0,
        'rush_yds'   => $rushYds,
        'rush_pg'    => $gp > 0 ? $rushYds / $gp : 0,
        'net_pass'   => $netPass,
        'net_pass_pg'=> $gp > 0 ? $netPass / $gp : 0,
        'firsts'     => $firsts,
        'firsts_pg'  => $gp > 0 ? $firsts / $gp : 0,
        'tos'        => $tos,
        'tos_pg'     => $gp > 0 ? $tos / $gp : 0,
        'conv3'      => (int)$ts["{$prefix}_conv3"],
        'att3'       => (int)$ts["{$prefix}_att3"],
        'pct3'       => $ts["{$prefix}_att3"] > 0 ? ($ts["{$prefix}_conv3"] / $ts["{$prefix}_att3"]) * 100 : 0,
        'conv4'      => (int)$ts["{$prefix}_conv4"],
        'att4'       => (int)$ts["{$prefix}_att4"],
        'pct4'       => $ts["{$prefix}_att4"] > 0 ? ($ts["{$prefix}_conv4"] / $ts["{$prefix}_att4"]) * 100 : 0,
        'conv2'      => (int)$ts["{$prefix}_conv2"],
        'att2'       => (int)$ts["{$prefix}_att2"],
        'pct2'       => $ts["{$prefix}_att2"] > 0 ? ($ts["{$prefix}_conv2"] / $ts["{$prefix}_att2"]) * 100 : 0,
        'rz_att'     => $rzAtt,
        'rz_td'      => $rzTd,
        'rz_fg'      => $rzFg,
        'rz_td_pct'  => $rzAtt > 0 ? ($rzTd / $rzAtt) * 100 : 0,
        'rz_sc_pct'  => $rzAtt > 0 ? (($rzTd + $rzFg) / $rzAtt) * 100 : 0,
        'rz_no_pct'  => $rzAtt > 0 ? ($rzEmpty / $rzAtt) * 100 : 0,
        'pen'        => (int)$ts["{$prefix}_pen"],
        'pen_yds'    => (int)$ts["{$prefix}_pen_yds"],
        'pen_pg'     => $gp > 0 ? $ts["{$prefix}_pen"] / $gp : 0,
        'pen_yds_pg' => $gp > 0 ? $ts["{$prefix}_pen_yds"] / $gp : 0,
        'top_tot'    => fmtTop($ts["{$prefix}_top_sec"]),
        'top_pg'     => $gp > 0 ? fmtTop($ts["{$prefix}_top_sec"] / $gp) : '0:00',
        'top_sec'    => (int)$ts["{$prefix}_top_sec"],
        // Passing
        'comp'       => $passComp,
        'comp_pg'    => $gp > 0 ? $passComp / $gp : 0,
        'pass_att'   => $passAtt,
        'pass_att_pg'=> $gp > 0 ? $passAtt / $gp : 0,
        'cmp_pct'    => $passAtt > 0 ? ($passComp / $passAtt) * 100 : 0,
        'gross_pass' => $grossPass,
        'gross_pg'   => $gp > 0 ? $grossPass / $gp : 0,
        'pass_td'    => $passTd,
        'pass_td_pg' => $gp > 0 ? $passTd / $gp : 0,
        'pass_int'   => $passInt,
        'pass_int_pg'=> $gp > 0 ? $passInt / $gp : 0,
        'sacked'     => $sacked,
        'sacked_pg'  => $gp > 0 ? $sacked / $gp : 0,
        'dropbacks'  => $dropbacks,
        'db_pg'      => $gp > 0 ? $dropbacks / $gp : 0,
        'yds_per_db' => $dropbacks > 0 ? $netPass / $dropbacks : 0,
        // Rushing
        'rush_att'   => $rushAtt,
        'rush_att_pg'=> $gp > 0 ? $rushAtt / $gp : 0,
        'rush_td'    => $rushTd,
        'rush_td_pg' => $gp > 0 ? $rushTd / $gp : 0,
        'ypc'        => $rushAtt > 0 ? $rushYds / $rushAtt : 0,
        // Overall Plays
        'tot_plays'  => $totPlays,
        'plays_pg'   => $gp > 0 ? $totPlays / $gp : 0,
        'yds_per_pl' => $totPlays > 0 ? $totYds / $totPlays : 0,
    ];
}

$u = buildSideStats('u', 'shady', $ts, $pMap, $rMap, $gp);
$c = buildSideStats('c', 'CPU',   $ts, $pMap, $rMap, $gp);

$uWins = (int)($ts['u_w'] ?? 0);
$cWins = (int)($ts['u_l'] ?? 0);
$ties  = (int)($ts['ties'] ?? 0);
$uPct  = $gp > 0 ? ($uWins + 0.5 * $ties) / $gp : 0;
$cPct  = $gp > 0 ? ($cWins + 0.5 * $ties) / $gp : 0;

function renderVsCard($title, $rows) {
    echo '<div class="vs-card">';
    echo '<h3>' . htmlspecialchars($title) . '</h3>';
    echo '<table><thead><tr><th>Category</th><th>shady</th><th>CPU</th></tr></thead><tbody>';
    foreach ($rows as list($label, $uDisp, $uVal, $cDisp, $cVal, $better)) {
        $uCls = '';
        $cCls = '';
        if ($better !== 'none' && abs($uVal - $cVal) > 0.0001) {
            if ($better === 'high') {
                if ($uVal > $cVal) $uCls = 'vs-edge'; else $cCls = 'vs-edge';
            } else {
                if ($uVal < $cVal) $uCls = 'vs-edge'; else $cCls = 'vs-edge';
            }
        }
        echo "<tr><td><strong>{$label}</strong></td><td class='{$uCls}'>{$uDisp}</td><td class='{$cCls}'>{$cDisp}</td></tr>";
    }
    echo '</tbody></table></div>';
}

$allUrl = "userVsCpu.php?season=" . urlencode($season) . "&diff=" . urlencode($diff) . "&phase=all";
$poUrl  = "userVsCpu.php?season=" . urlencode($season) . "&diff=" . urlencode($diff) . "&phase=po";
$regUrl = "userVsCpu.php?season=" . urlencode($season) . "&diff=" . urlencode($diff) . "&phase=reg";
?>

<div class="flex-row" id="table-header-bar" style="flex-wrap: wrap; gap: 16px; align-items: center;">
    <h1>shady vs. CPU</h1>

    <form method="get" action="userVsCpu.php" style="display:flex; gap:10px; align-items:center;">
        <input type="hidden" name="phase" value="<?php echo htmlspecialchars($phase); ?>">

        <select class="season-select" name="season" onchange="this.form.submit()">
            <option value="Total" <?php if ($season === 'Total') echo 'selected'; ?>>All Seasons</option>
            <?php foreach ($allSeasons as $yr): ?>
                <option value="<?php echo $yr; ?>" <?php if ($season == $yr) echo 'selected'; ?>>
                    <?php echo $yr; ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="season-select" name="diff" onchange="this.form.submit()">
            <option value="all" <?php if ($diff === 'all') echo 'selected'; ?>>All Difficulties</option>
            <?php foreach ($allDiffs as $d): ?>
                <option value="<?php echo htmlspecialchars($d); ?>" <?php if ($diff === $d) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($d); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <div style="display:flex; gap:6px;">
        <a class="stat-tab <?php echo ($phase === 'all') ? 'active' : ''; ?>" href="<?php echo $allUrl; ?>">Overall</a>
        <a class="stat-tab <?php echo ($phase === 'po') ? 'active' : ''; ?>" href="<?php echo $poUrl; ?>">Playoffs Only</a>
        <a class="stat-tab <?php echo ($phase === 'reg') ? 'active' : ''; ?>" href="<?php echo $regUrl; ?>">Regular Season Only</a>
    </div>
</div>

<!-- Head-to-Head Summary Banner -->
<div class="vs-banner">
    <div>
        <h2>shady</h2>
        <strong><?php echo "{$uWins}-{$cWins}" . ($ties > 0 ? "-{$ties}" : ""); ?></strong> (<?php echo sprintf('%.3f', $uPct); ?>)
    </div>

    <div class="vs-center">
        <?php echo $gp; ?> Games Played
    </div>

    <div>
        <h2>CPU</h2>
        <strong><?php echo "{$cWins}-{$uWins}" . ($ties > 0 ? "-{$ties}" : ""); ?></strong> (<?php echo sprintf('%.3f', $cPct); ?>)
    </div>
</div>

<?php if ($gp === 0): ?>
    <p>No head-to-head games found for the selected filters.</p>
<?php else: ?>

<div class="vs-grid">
<?php
// CARD 1: SCORING, YARDAGE & DISCIPLINE
renderVsCard("Scoring, Yardage & Discipline (Per Gm / Total)", [
    ['Points',          sprintf('%.1f (%s)', $u['score_pg'], number_format($u['score'])),     $u['score_pg'],    sprintf('%.1f (%s)', $c['score_pg'], number_format($c['score'])),     $c['score_pg'],    'high'],
    ['Total Net Yards', sprintf('%.1f (%s)', $u['tot_pg'], number_format($u['tot_yds'])),     $u['tot_pg'],      sprintf('%.1f (%s)', $c['tot_pg'], number_format($c['tot_yds'])),     $c['tot_pg'],      'high'],
    ['Net Pass Yards',  sprintf('%.1f (%s)', $u['net_pass_pg'], number_format($u['net_pass'])),$u['net_pass_pg'], sprintf('%.1f (%s)', $c['net_pass_pg'], number_format($c['net_pass'])),$c['net_pass_pg'], 'high'],
    ['Rushing Yards',   sprintf('%.1f (%s)', $u['rush_pg'], number_format($u['rush_yds'])),   $u['rush_pg'],     sprintf('%.1f (%s)', $c['rush_pg'], number_format($c['rush_yds'])),   $c['rush_pg'],     'high'],
    ['First Downs',     sprintf('%.1f (%s)', $u['firsts_pg'], number_format($u['firsts'])),   $u['firsts_pg'],   sprintf('%.1f (%s)', $c['firsts_pg'], number_format($c['firsts'])),   $c['firsts_pg'],   'high'],
    ['Turnovers',       sprintf('%.1f (%d)', $u['tos_pg'], $u['tos']),                        $u['tos_pg'],      sprintf('%.1f (%d)', $c['tos_pg'], $c['tos']),                        $c['tos_pg'],      'low'],
    ['Penalties - Yds', sprintf('%.1f - %.1f (%d - %d)', $u['pen_pg'], $u['pen_yds_pg'], $u['pen'], $u['pen_yds']), $u['pen_yds'], sprintf('%.1f - %.1f (%d - %d)', $c['pen_pg'], $c['pen_yds_pg'], $c['pen'], $c['pen_yds']), $c['pen_yds'], 'low'],
    ['Time of Poss.',   "{$u['top_pg']} ({$u['top_tot']})",                                   $u['top_sec'],     "{$c['top_pg']} ({$c['top_tot']})",                                   $c['top_sec'],     'high'],
]);

// CARD 2: PLAY VOLUME, CONVERSIONS & RED ZONE
renderVsCard("Play Volume, Conversions & Red Zone", [
    ['Total Plays / Gm (Tot)', sprintf('%.1f (%s)', $u['plays_pg'], number_format($u['tot_plays'])), $u['plays_pg'],   sprintf('%.1f (%s)', $c['plays_pg'], number_format($c['tot_plays'])), $c['plays_pg'],   'none'],
    ['Pass Plays / Gm (Tot)',  sprintf('%.1f (%s)', $u['db_pg'], number_format($u['dropbacks'])),    $u['db_pg'],      sprintf('%.1f (%s)', $c['db_pg'], number_format($c['dropbacks'])),    $c['db_pg'],      'none'],
    ['Rush Plays / Gm (Tot)',  sprintf('%.1f (%s)', $u['rush_att_pg'], number_format($u['rush_att'])),$u['rush_att_pg'],sprintf('%.1f (%s)', $c['rush_att_pg'], number_format($c['rush_att'])),$c['rush_att_pg'],'none'],
    ['Yards / Play',           sprintf('%.2f', $u['yds_per_pl']),                                    $u['yds_per_pl'], sprintf('%.2f', $c['yds_per_pl']),                                    $c['yds_per_pl'], 'high'],
    ['3rd Down % (Conv/Att)',  sprintf('%.1f%% (%d/%d)', $u['pct3'], $u['conv3'], $u['att3']),        $u['pct3'],       sprintf('%.1f%% (%d/%d)', $c['pct3'], $c['conv3'], $c['att3']),        $c['pct3'],       'high'],
    ['4th Down % (Conv/Att)',  sprintf('%.1f%% (%d/%d)', $u['pct4'], $u['conv4'], $u['att4']),        $u['pct4'],       sprintf('%.1f%% (%d/%d)', $c['pct4'], $c['conv4'], $c['att4']),        $c['pct4'],       'high'],
    ['2PT Conv % (Conv/Att)',  sprintf('%.1f%% (%d/%d)', $u['pct2'], $u['conv2'], $u['att2']),        $u['pct2'],       sprintf('%.1f%% (%d/%d)', $c['pct2'], $c['conv2'], $c['att2']),        $c['pct2'],       'high'],
    ['Red Zone TD % (TD/Att)', sprintf('%.1f%% (%d/%d)', $u['rz_td_pct'], $u['rz_td'], $u['rz_att']), $u['rz_td_pct'],  sprintf('%.1f%% (%d/%d)', $c['rz_td_pct'], $c['rz_td'], $c['rz_att']), $c['rz_td_pct'],  'high'],
    ['Red Zone Score % (FG)',  sprintf('%.1f%% (%d FG)', $u['rz_sc_pct'], $u['rz_fg']),               $u['rz_sc_pct'],  sprintf('%.1f%% (%d FG)', $c['rz_sc_pct'], $c['rz_fg']),               $c['rz_sc_pct'],  'high'],
    ['Red Zone Empty %',       sprintf('%.1f%%', $u['rz_no_pct']),                                    $u['rz_no_pct'],  sprintf('%.1f%%', $c['rz_no_pct']),                                    $c['rz_no_pct'],  'low'],
]);

// CARD 3: PASSING BREAKDOWN
renderVsCard("Passing Breakdown (Per Gm / Total)", [
    ['Completions',         sprintf('%.1f (%s)', $u['comp_pg'], number_format($u['comp'])),         $u['comp_pg'],     sprintf('%.1f (%s)', $c['comp_pg'], number_format($c['comp'])),         $c['comp_pg'],     'high'],
    ['Pass Attempts',       sprintf('%.1f (%s)', $u['pass_att_pg'], number_format($u['pass_att'])), $u['pass_att_pg'], sprintf('%.1f (%s)', $c['pass_att_pg'], number_format($c['pass_att'])), $c['pass_att_pg'], 'none'],
    ['Completion %',        sprintf('%.1f%%', $u['cmp_pct']),                                       $u['cmp_pct'],     sprintf('%.1f%%', $c['cmp_pct']),                                       $c['cmp_pct'],     'high'],
    ['Gross Pass Yards',    sprintf('%.1f (%s)', $u['gross_pg'], number_format($u['gross_pass'])),  $u['gross_pg'],    sprintf('%.1f (%s)', $c['gross_pg'], number_format($c['gross_pass'])),  $c['gross_pg'],    'high'],
    ['Passing TDs',         sprintf('%.1f (%d)', $u['pass_td_pg'], $u['pass_td']),                  $u['pass_td_pg'],  sprintf('%.1f (%d)', $c['pass_td_pg'], $c['pass_td']),                  $c['pass_td_pg'],  'high'],
    ['Interceptions',       sprintf('%.1f (%d)', $u['pass_int_pg'], $u['pass_int']),                $u['pass_int_pg'], sprintf('%.1f (%d)', $c['pass_int_pg'], $c['pass_int']),                $c['pass_int_pg'], 'low'],
    ['Times Sacked',        sprintf('%.1f (%d)', $u['sacked_pg'], $u['sacked']),                    $u['sacked_pg'],   sprintf('%.1f (%d)', $c['sacked_pg'], $c['sacked']),                    $c['sacked_pg'],   'low'],
    ['Net Pass Yds / Play', sprintf('%.2f', $u['yds_per_db']),                                      $u['yds_per_db'],  sprintf('%.2f', $c['yds_per_db']),                                      $c['yds_per_db'],  'high'],
]);

// CARD 4: RUSHING BREAKDOWN
renderVsCard("Rushing Breakdown (Per Gm / Total)", [
    ['Rush Attempts',       sprintf('%.1f (%s)', $u['rush_att_pg'], number_format($u['rush_att'])), $u['rush_att_pg'], sprintf('%.1f (%s)', $c['rush_att_pg'], number_format($c['rush_att'])), $c['rush_att_pg'], 'none'],
    ['Rushing Yards',       sprintf('%.1f (%s)', $u['rush_pg'], number_format($u['rush_yds'])),     $u['rush_pg'],     sprintf('%.1f (%s)', $c['rush_pg'], number_format($c['rush_yds'])),     $c['rush_pg'],     'high'],
    ['Rushing TDs',         sprintf('%.1f (%d)', $u['rush_td_pg'], $u['rush_td']),                  $u['rush_td_pg'],  sprintf('%.1f (%d)', $c['rush_td_pg'], $c['rush_td']),                  $c['rush_td_pg'],  'high'],
    ['Yards / Carry',       sprintf('%.2f', $u['ypc']),                                             $u['ypc'],         sprintf('%.2f', $c['ypc']),                                             $c['ypc'],         'high'],
]);
?>
</div>

<?php endif; ?>
<?php $conn = null; ?>
</body>
</html>
