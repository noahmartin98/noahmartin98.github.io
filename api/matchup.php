<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>Team Matchup Preview</title>
    <style>
        .matchup-banner {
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
        .matchup-banner h2 {
            margin: 0 0 4px 0;
            color: #1b5e20;
        }
        .matchup-at {
            font-size: 1.4rem;
            font-weight: bold;
            color: #04AA6D;
        }
        .tape-table {
            width: 100%;
            max-width: 1100px;
            margin-bottom: 24px;
        }
        .tape-table th, .tape-table td {
            text-align: center;
        }
        .tape-edge {
            background-color: #e8f5e9;
            font-weight: bold;
            color: #1b5e20;
        }
        .leaders-split {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            max-width: 1100px;
            margin-bottom: 24px;
        }
        .leader-box {
            background: #fff;
            border: 1px solid #c8e6c9;
            border-radius: 8px;
            padding: 12px 14px;
        }
        .leader-box h3 {
            margin-top: 0;
            border-bottom: 2px solid #04AA6D;
            padding-bottom: 4px;
            color: #1b5e20;
        }
    </style>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$allSeasons = getSeasons($conn, 'game');
$defaultSeason = !empty($allSeasons) ? end($allSeasons) : '2014';

$allTeams = $conn->query("SELECT Team_ID, Team_Name, Short, Abbr FROM team ORDER BY Team_Name ASC")->fetchAll(PDO::FETCH_ASSOC);

$awayId = isset($_GET['away']) ? (int)$_GET['away'] : ($allTeams[0]['Team_ID'] ?? 1);
$homeId = isset($_GET['home']) ? (int)$_GET['home'] : ($allTeams[1]['Team_ID'] ?? 2);
$season = $_GET['season'] ?? $defaultSeason;

require 'navbar.php';

// Helper to fetch a team's full season summary (totals + per-game)
function getTeamSeasonProfile($conn, $teamId, $season) {
    $tInfoStmt = $conn->prepare("SELECT Team_ID, Team_Name, Short, Abbr FROM team WHERE Team_ID = :tid");
    $tInfoStmt->execute([':tid' => $teamId]);
    $info = $tInfoStmt->fetch(PDO::FETCH_ASSOC) ?: ['Team_ID' => $teamId, 'Team_Name' => 'Unknown', 'Short' => 'Unknown', 'Abbr' => 'UNK'];

    $sql = "SELECT 
                COUNT(*) AS gp,
                SUM(CASE WHEN t1.score > t2.score THEN 1 ELSE 0 END) AS w,
                SUM(CASE WHEN t1.score < t2.score THEN 1 ELSE 0 END) AS l,
                SUM(CASE WHEN t1.score = t2.score THEN 1 ELSE 0 END) AS t,
                -- Offense
                SUM(t1.score) AS pf,
                SUM(t1.rush + t1.pass) AS tot_yds,
                SUM(t1.pass) AS pass_yds,
                SUM(t1.rush) AS rush_yds,
                SUM(t1.firsts) AS firsts,
                SUM(t1.conv3) AS conv3,
                SUM(t1.att3) AS att3,
                SUM(t1.rz_rd) AS rz_td,
                SUM(t1.rz_att) AS rz_att,
                SUM(t1.`to`) AS giveaways,
                SUM(t1.sacked) AS sacks_allowed,
                -- Defense & Discipline
                SUM(t2.score) AS pa,
                SUM(t2.rush + t2.pass) AS yds_allowed,
                SUM(t2.pass) AS pass_yds_allowed,
                SUM(t2.rush) AS rush_yds_allowed,
                SUM(t2.firsts) AS firsts_allowed,
                SUM(t2.conv3) AS opp_conv3,
                SUM(t2.att3) AS opp_att3,
                SUM(t2.rz_rd) AS opp_rz_td,
                SUM(t2.rz_att) AS opp_rz_att,
                SUM(t2.`to`) AS takeaways,
                SUM(t2.sacked) AS sacks,
                SUM(t1.penalties) AS penalties,
                SUM(t1.pen_yds) AS pen_yds
            FROM team_statline t1
            INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
            INNER JOIN game g ON t1.game_id = g.game_id
            WHERE t1.team_id = :tid AND g.season = :season";

    $stmt = $conn->prepare($sql);
    $stmt->execute([':tid' => $teamId, ':season' => $season]);
    $s = $stmt->fetch(PDO::FETCH_ASSOC);

    $gp = (int)($s['gp'] ?? 0);
    $s['gp']  = $gp;
    $s['rec'] = "{$s['w']}-{$s['l']}" . ($s['t'] > 0 ? "-{$s['t']}" : "");

    // Offense per-game & rates
    $s['ppg']       = $gp > 0 ? $s['pf'] / $gp : 0;
    $s['tot_pg']    = $gp > 0 ? $s['tot_yds'] / $gp : 0;
    $s['pass_pg']   = $gp > 0 ? $s['pass_yds'] / $gp : 0;
    $s['rush_pg']   = $gp > 0 ? $s['rush_yds'] / $gp : 0;
    $s['third_pct'] = $s['att3'] > 0 ? ($s['conv3'] / $s['att3']) * 100 : 0;
    $s['rz_pct']    = $s['rz_att'] > 0 ? ($s['rz_td'] / $s['rz_att']) * 100 : 0;

    // Defense per-game & rates
    $s['papg']          = $gp > 0 ? $s['pa'] / $gp : 0;
    $s['allw_pg']       = $gp > 0 ? $s['yds_allowed'] / $gp : 0;
    $s['pass_allw_pg']  = $gp > 0 ? $s['pass_yds_allowed'] / $gp : 0;
    $s['rush_allw_pg']  = $gp > 0 ? $s['rush_yds_allowed'] / $gp : 0;
    $s['opp_third_pct'] = $s['opp_att3'] > 0 ? ($s['opp_conv3'] / $s['opp_att3']) * 100 : 0;
    $s['opp_rz_pct']    = $s['opp_rz_att'] > 0 ? ($s['opp_rz_td'] / $s['opp_rz_att']) * 100 : 0;
    $s['to_diff']       = (int)$s['takeaways'] - (int)$s['giveaways'];
    $s['sacks_allw_pg'] = $gp > 0 ? $s['sacks_allowed'] / $gp : 0;
    $s['ga_pg']         = $gp > 0 ? $s['giveaways'] / $gp : 0;
    $s['sacks_pg']      = $gp > 0 ? $s['sacks'] / $gp : 0;
    $s['ta_pg']         = $gp > 0 ? $s['takeaways'] / $gp : 0;
    $s['to_diff_pg']    = $gp > 0 ? $s['to_diff'] / $gp : 0;

    return ['info' => $info, 'stats' => $s];
}

// Helper to fetch a team's individual stat leaders for that season
function getTeamSeasonLeaders($conn, $teamId, $season) {
    $queries = [
        'Passer'   => ["pass_statline", "Yds",  "SUM(Yds) AS v1, SUM(TD) AS v2, SUM(INTR) AS v3", "playerPagePass.php"],
        'Rusher'   => ["rush_statline", "Yds",  "SUM(Yds) AS v1, SUM(Att) AS v2, SUM(TD) AS v3",  "playerPageRush.php"],
        'Receiver' => ["rec_statline",  "Yds",  "SUM(Yds) AS v1, SUM(Rec) AS v2, SUM(TD) AS v3",  "playerPageRec.php"],
        'Sacks'    => ["def_statline",  "Sack", "SUM(Sack) AS v1, SUM(TFL) AS v2, 0 AS v3",       "playerPageDef.php"],
        'INTs'     => ["def_statline",  "INTR", "SUM(INTR) AS v1, SUM(PDEF) AS v2, 0 AS v3",      "playerPageDef.php"],
    ];

    $out = [];
    foreach ($queries as $label => list($tbl, $ord, $cols, $page)) {
        $sql = "SELECT p.Player_ID, p.Player_Name, $cols
                FROM $tbl s
                INNER JOIN player p ON s.Player_ID = p.Player_ID
                INNER JOIN game g ON s.Game_ID = g.game_id
                WHERE s.Team_ID = :tid AND g.season = :season
                GROUP BY p.Player_ID, p.Player_Name
                HAVING v1 > 0
                ORDER BY v1 DESC
                LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->execute([':tid' => $teamId, ':season' => $season]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $row['page'] = $page;
        $out[$label] = $row ?: null;
    }
    return $out;
}

$away = getTeamSeasonProfile($conn, $awayId, $season);
$home = getTeamSeasonProfile($conn, $homeId, $season);

$awayLeaders = getTeamSeasonLeaders($conn, $awayId, $season);
$homeLeaders = getTeamSeasonLeaders($conn, $homeId, $season);

// Fetch ALL-TIME head-to-head matchups between these two teams across all seasons
$h2hSql = "SELECT 
                g.game_id, g.season, g.week, g.game_date, g.ot,
                t1.home_away AS away_loc, t1.score AS away_team_score, t1.team_user AS away_team_user,
                t2.score AS home_team_score, t2.team_user AS home_team_user
           FROM game g
           INNER JOIN team_statline t1 ON g.game_id = t1.game_id AND t1.team_id = :away_id
           INNER JOIN team_statline t2 ON g.game_id = t2.game_id AND t2.team_id = :home_id
           ORDER BY g.game_id DESC";
$h2hStmt = $conn->prepare($h2hSql);
$h2hStmt->execute([':away_id' => $awayId, ':home_id' => $homeId]);
$h2hGames = $h2hStmt->fetchAll(PDO::FETCH_ASSOC);

$awayH2HWins = 0; $homeH2HWins = 0; $h2hTies = 0;
foreach ($h2hGames as $hg) {
    if ($hg['away_team_score'] > $hg['home_team_score']) $awayH2HWins++;
    elseif ($hg['home_team_score'] > $hg['away_team_score']) $homeH2HWins++;
    else $h2hTies++;
}

$swapUrl = "matchup.php?away=" . urlencode($homeId) . "&home=" . urlencode($awayId) . "&season=" . urlencode($season);
?>

<h1>Team Matchup Preview</h1>

<!-- Matchup Selector Bar -->
<form method="get" action="matchup.php" class="flex-row" style="flex-wrap: wrap; gap: 12px; margin-top: 10px;">
    <div>
        <label><strong>Away Team:</strong></label>
        <select class="season-select" name="away" onchange="this.form.submit()">
            <?php foreach ($allTeams as $tm): ?>
                <option value="<?php echo $tm['Team_ID']; ?>" <?php if ($tm['Team_ID'] == $awayId) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($tm['Team_Name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <a class="stat-tab" href="<?php echo $swapUrl; ?>" title="Swap Away & Home Teams">⇄ Swap</a>

    <div>
        <label><strong>Home Team:</strong></label>
        <select class="season-select" name="home" onchange="this.form.submit()">
            <?php foreach ($allTeams as $tm): ?>
                <option value="<?php echo $tm['Team_ID']; ?>" <?php if ($tm['Team_ID'] == $homeId) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($tm['Team_Name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label><strong>Season:</strong></label>
        <select class="season-select" name="season" onchange="this.form.submit()">
            <?php foreach ($allSeasons as $yr): ?>
                <option value="<?php echo $yr; ?>" <?php if ($yr == $season) echo 'selected'; ?>>
                    <?php echo $yr; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<!-- Broadcast Header Banner (Away on Left, Home on Right) -->
<div class="matchup-banner">
    <div>
        <span style="font-size:0.8rem; text-transform:uppercase; color:#555;">Away</span>
        <h2><a class="leader" href="/api/teamPage.php?teamid=<?php echo $awayId; ?>&season=<?php echo urlencode($season); ?>"><?php echo htmlspecialchars($away['info']['Team_Name']); ?></a></h2>
        <strong><?php echo $away['stats']['rec']; ?></strong> (<?php echo $away['stats']['gp']; ?> GP)
    </div>

    <div class="matchup-at">@</div>

    <div>
        <span style="font-size:0.8rem; text-transform:uppercase; color:#555;">Home</span>
        <h2><a class="leader" href="/api/teamPage.php?teamid=<?php echo $homeId; ?>&season=<?php echo urlencode($season); ?>"><?php echo htmlspecialchars($home['info']['Team_Name']); ?></a></h2>
        <strong><?php echo $home['stats']['rec']; ?></strong> (<?php echo $home['stats']['gp']; ?> GP)
    </div>
</div>

<!-- 1. TEAM STATS (OFFENSE & DEFENSE) -->
<?php
$aS = $away['stats'];
$hS = $home['stats'];

function renderTapeTable($title, $awayShort, $homeShort, $rows) {
    echo "<h2>" . htmlspecialchars($title) . "</h2>";
    echo '<table class="tape-table">';
    echo '<thead><tr><th style="width:35%;">' . htmlspecialchars($awayShort) . ' (Away)</th><th style="width:30%;">Stat Category</th><th style="width:35%;">' . htmlspecialchars($homeShort) . ' (Home)</th></tr></thead>';
    echo '<tbody>';
    foreach ($rows as list($label, $aDisp, $aVal, $hDisp, $hVal, $better)) {
        $aCls = '';
        $hCls = '';
        if ($aVal != $hVal) {
            if ($better === 'high') {
                if ($aVal > $hVal) $aCls = 'tape-edge'; else $hCls = 'tape-edge';
            } else {
                if ($aVal < $hVal) $aCls = 'tape-edge'; else $hCls = 'tape-edge';
            }
        }
        echo "<tr><td class='{$aCls}'>{$aDisp}</td><td><strong>{$label}</strong></td><td class='{$hCls}'>{$hDisp}</td></tr>";
    }
    echo '</tbody></table>';
}

$offenseTape = [
    ['Points / Game (Total)',     sprintf('%.1f (%d)', $aS['ppg'], $aS['pf']),                        $aS['ppg'],       sprintf('%.1f (%d)', $hS['ppg'], $hS['pf']),                        $hS['ppg'],       'high'],
    ['Total Yards / Gm (Tot)',    sprintf('%.1f (%s)', $aS['tot_pg'], number_format($aS['tot_yds'])),  $aS['tot_pg'],    sprintf('%.1f (%s)', $hS['tot_pg'], number_format($hS['tot_yds'])),  $hS['tot_pg'],    'high'],
    ['Pass Yards / Gm (Tot)',     sprintf('%.1f (%s)', $aS['pass_pg'], number_format($aS['pass_yds'])),$aS['pass_pg'],   sprintf('%.1f (%s)', $hS['pass_pg'], number_format($hS['pass_yds'])),$hS['pass_pg'],   'high'],
    ['Rush Yards / Gm (Tot)',     sprintf('%.1f (%s)', $aS['rush_pg'], number_format($aS['rush_yds'])),$aS['rush_pg'],   sprintf('%.1f (%s)', $hS['rush_pg'], number_format($hS['rush_yds'])),$hS['rush_pg'],   'high'],
    ['3rd Down % (Conv/Att)',     sprintf('%.1f%% (%d/%d)', $aS['third_pct'], $aS['conv3'], $aS['att3']), $aS['third_pct'], sprintf('%.1f%% (%d/%d)', $hS['third_pct'], $hS['conv3'], $hS['att3']), $hS['third_pct'], 'high'],
    ['Red Zone TD % (TD/Att)',    sprintf('%.1f%% (%d/%d)', $aS['rz_pct'], $aS['rz_td'], $aS['rz_att']),  $aS['rz_pct'],    sprintf('%.1f%% (%d/%d)', $hS['rz_pct'], $hS['rz_td'], $hS['rz_att']),  $hS['rz_pct'],    'high'],
    ['Sacks Allowed / Gm (Tot)',  sprintf('%.1f (%d)', $aS['sacks_allw_pg'], $aS['sacks_allowed']),    $aS['sacks_allw_pg'], sprintf('%.1f (%d)', $hS['sacks_allw_pg'], $hS['sacks_allowed']),  $hS['sacks_allw_pg'], 'low'],
    ['Giveaways / Gm (Tot)',      sprintf('%.1f (%d)', $aS['ga_pg'], $aS['giveaways']),                $aS['ga_pg'],     sprintf('%.1f (%d)', $hS['ga_pg'], $hS['giveaways']),                $hS['ga_pg'],     'low'],
];

$defenseTape = [
    ['Points Allowed / Gm (Tot)',     sprintf('%.1f (%d)', $aS['papg'], $aS['pa']),                                   $aS['papg'],         sprintf('%.1f (%d)', $hS['papg'], $hS['pa']),                                   $hS['papg'],         'low'],
    ['Total Yds Allowed / Gm (Tot)',  sprintf('%.1f (%s)', $aS['allw_pg'], number_format($aS['yds_allowed'])),        $aS['allw_pg'],      sprintf('%.1f (%s)', $hS['allw_pg'], number_format($hS['yds_allowed'])),        $hS['allw_pg'],      'low'],
    ['Pass Yds Allowed / Gm (Tot)',   sprintf('%.1f (%s)', $aS['pass_allw_pg'], number_format($aS['pass_yds_allowed'])), $aS['pass_allw_pg'], sprintf('%.1f (%s)', $hS['pass_allw_pg'], number_format($hS['pass_yds_allowed'])), $hS['pass_allw_pg'], 'low'],
    ['Rush Yds Allowed / Gm (Tot)',   sprintf('%.1f (%s)', $aS['rush_allw_pg'], number_format($aS['rush_yds_allowed'])), $aS['rush_allw_pg'], sprintf('%.1f (%s)', $hS['rush_allw_pg'], number_format($hS['rush_yds_allowed'])), $hS['rush_allw_pg'], 'low'],
    ['Opp 3rd Down % (Conv/Att)',     sprintf('%.1f%% (%d/%d)', $aS['opp_third_pct'], $aS['opp_conv3'], $aS['opp_att3']), $aS['opp_third_pct'], sprintf('%.1f%% (%d/%d)', $hS['opp_third_pct'], $hS['opp_conv3'], $hS['opp_att3']), $hS['opp_third_pct'], 'low'],
    ['Opp Red Zone TD % (TD/Att)',    sprintf('%.1f%% (%d/%d)', $aS['opp_rz_pct'], $aS['opp_rz_td'], $aS['opp_rz_att']),  $aS['opp_rz_pct'],    sprintf('%.1f%% (%d/%d)', $hS['opp_rz_pct'], $hS['opp_rz_td'], $hS['opp_rz_att']),  $hS['opp_rz_pct'],    'low'],
    ['Sacks / Gm (Tot)',              sprintf('%.1f (%d)', $aS['sacks_pg'], $aS['sacks']),                            $aS['sacks_pg'],     sprintf('%.1f (%d)', $hS['sacks_pg'], $hS['sacks']),                            $hS['sacks_pg'],     'high'],
    ['Takeaways / Gm (Tot)',          sprintf('%.1f (%d)', $aS['ta_pg'], $aS['takeaways']),                           $aS['ta_pg'],        sprintf('%.1f (%d)', $hS['ta_pg'], $hS['takeaways']),                           $hS['ta_pg'],        'high'],
    ['Turnover Diff / Gm (Tot)',      sprintf('%+.1f (%+d)', $aS['to_diff_pg'], $aS['to_diff']),                      $aS['to_diff_pg'],   sprintf('%+.1f (%+d)', $hS['to_diff_pg'], $hS['to_diff']),                      $hS['to_diff_pg'],   'high'],
    ['Penalties - Yards',             "{$aS['penalties']}-{$aS['pen_yds']}",                                          $aS['pen_yds'],      "{$hS['penalties']}-{$hS['pen_yds']}",                                          $hS['pen_yds'],      'low'],
];

renderTapeTable("{$season} Offense", $away['info']['Short'], $home['info']['Short'], $offenseTape);
renderTapeTable("{$season} Defense", $away['info']['Short'], $home['info']['Short'], $defenseTape);
?>

<!-- 2. SEASON STAT LEADERS (AWAY LEFT vs HOME RIGHT) -->
<h2><?php echo htmlspecialchars($season); ?> Team Leaders</h2>
<div class="leaders-split">
    <?php
    $sides = [
        ['team' => $away['info'], 'leaders' => $awayLeaders, 'side' => 'Away'],
        ['team' => $home['info'], 'leaders' => $homeLeaders, 'side' => 'Home'],
    ];

    foreach ($sides as $sObj) {
        echo '<div class="leader-box">';
        echo '<h3>' . htmlspecialchars($sObj['team']['Team_Name']) . ' (' . $sObj['side'] . ')</h3>';
        echo '<table style="width:100%; margin:0;">';
        echo '<thead><tr><th>Category</th><th>Player</th><th>Stats</th></tr></thead><tbody>';

        foreach ($sObj['leaders'] as $cat => $ldr) {
            if (!$ldr || empty($ldr['Player_Name'])) {
                echo "<tr><td><strong>{$cat}</strong></td><td>—</td><td>—</td></tr>";
                continue;
            }
            $pUrl = "/api/{$ldr['page']}?playerid={$ldr['Player_ID']}&season=" . urlencode($season);
            if ($cat === 'Passer')       $statStr = number_format($ldr['v1']) . " Yds, {$ldr['v2']} TD, {$ldr['v3']} INT";
            elseif ($cat === 'Rusher')   $statStr = number_format($ldr['v1']) . " Yds, {$ldr['v2']} Att, {$ldr['v3']} TD";
            elseif ($cat === 'Receiver') $statStr = number_format($ldr['v1']) . " Yds, {$ldr['v2']} Rec, {$ldr['v3']} TD";
            elseif ($cat === 'Sacks')    $statStr = number_format((float)$ldr['v1'], 1) . " Sacks, {$ldr['v2']} TFL";
            else                         $statStr = "{$ldr['v1']} INT, {$ldr['v2']} PDEF";

            echo "<tr><td><strong>{$cat}</strong></td><td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($ldr['Player_Name']) . "</a></td><td>{$statStr}</td></tr>";
        }

        echo '</tbody></table></div>';
    }
    ?>
</div>

<!-- 3. ALL-TIME HEAD-TO-HEAD HISTORY -->
<?php
$seriesSummary = "{$away['info']['Short']} {$awayH2HWins} – {$home['info']['Short']} {$homeH2HWins}" . ($h2hTies > 0 ? " – {$h2hTies} Ties" : "");
?>
<h2>All-Time Head-to-Head History (<?php echo htmlspecialchars($seriesSummary); ?>)</h2>

<?php
if (empty($h2hGames)) {
    echo "<p>These two teams have never played each other in the database yet.</p>";
} else {
    echo '<table style="width:100%; max-width:1100px; margin-bottom:24px;">';
    echo '<thead><tr><th>Season</th><th>Week</th><th>Date</th><th>OT</th><th>Away</th><th>Score</th><th>Home</th><th>Users</th><th></th></tr></thead>';
    echo '<tbody>';
    foreach ($h2hGames as $hg) {
        $gUrl = "/api/gamePage.php?gameid={$hg['game_id']}";
        if ($hg['away_loc'] === 'Away') {
            $gAwayName  = $away['info']['Short'];
            $gAwayScore = $hg['away_team_score'];
            $gHomeName  = $home['info']['Short'];
            $gHomeScore = $hg['home_team_score'];
            $usersStr   = "{$hg['away_team_user']} @ {$hg['home_team_user']}";
        } else {
            $gAwayName  = $home['info']['Short'];
            $gAwayScore = $hg['home_team_score'];
            $gHomeName  = $away['info']['Short'];
            $gHomeScore = $hg['away_team_score'];
            $usersStr   = "{$hg['home_team_user']} @ {$hg['away_team_user']}";
        }
        $aCls = ($gAwayScore > $gHomeScore) ? 'winner' : '';
        $hCls = ($gHomeScore > $gAwayScore) ? 'winner' : '';

        echo "<tr>";
        echo "<td>{$hg['season']}</td>";
        echo "<td>{$hg['week']}</td>";
        echo "<td>{$hg['game_date']}</td>";
        echo "<td>{$hg['ot']}</td>";
        echo "<td class='{$aCls}'>" . htmlspecialchars($gAwayName) . "</td>";
        echo "<td><strong>{$gAwayScore} – {$gHomeScore}</strong></td>";
        echo "<td class='{$hCls}'>" . htmlspecialchars($gHomeName) . "</td>";
        echo "<td>{$usersStr}</td>";
        echo "<td class='link'><a class='leader' href='{$gUrl}'>Box Score</a></td>";
        echo "</tr>";
    }
    echo '</tbody></table>';
}

$conn = null;
?>
</body>
</html>
