<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>Team Season Report</title>
    <style>
        .report-wrapper {
            max-width: 1050px;
            margin: 0 auto;
        }
        .report-header {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 20px;
            align-items: start;
            margin-top: 12px;
            margin-bottom: 16px;
        }
        .splits-table {
            width: auto;
            min-width: 300px;
            margin: 0;
        }
        .splits-table th, .splits-table td {
            text-align: center;
            padding: 5px 12px;
        }
        .splits-table td:first-child, .splits-table th:first-child {
            text-align: left;
        }
        .report-section-title {
            text-align: center;
            margin: 18px 0 6px 0;
            color: #1b5e20;
            border-bottom: 2px solid #04AA6D;
            padding-bottom: 3px;
        }
        .report-table {
            width: 100%;
            margin-bottom: 16px;
        }
        .report-table th, .report-table td {
            text-align: center;
            padding: 5px 8px;
        }
        .report-table td:first-child, .report-table th:first-child {
            text-align: left;
        }

        /* Ultra-compact single-page portrait print layout */
        @media print {
            @page {
                size: portrait;
                margin: 0.22in;
            }
            .navbar, .no-print, form, select, button, a.home {
                display: none !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 8pt !important;
                line-height: 1.15 !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .report-wrapper {
                max-width: 100% !important;
                width: 100% !important;
            }
            .report-header {
                margin-top: 0 !important;
                margin-bottom: 6px !important;
                gap: 10px !important;
            }
            .report-header h1 {
                font-size: 14pt !important;
                margin: 0 !important;
            }
            .report-header p {
                margin: 2px 0 0 0 !important;
                font-size: 8.5pt !important;
            }
            .report-section-title {
                margin: 6px 0 2px 0 !important;
                padding-bottom: 1px !important;
                font-size: 9pt !important;
                color: #000 !important;
                border-bottom: 1px solid #000 !important;
            }
            .report-table, .splits-table {
                margin-bottom: 5px !important;
                page-break-inside: avoid;
            }
            .report-table th, .splits-table th {
                background-color: #e0e0e0 !important;
                color: #000000 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                padding: 1.5px 4px !important;
                font-size: 7.5pt !important;
            }
            .report-table td, .splits-table td {
                padding: 1.5px 4px !important;
                font-size: 7.5pt !important;
            }
            .print-two-col {
                display: grid !important;
                grid-template-columns: 1fr 1fr;
                gap: 10px;
                align-items: start;
            }
            a {
                color: #000000 !important;
                text-decoration: none !important;
            }
        }
    </style>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$teamid = $_GET['teamid'] ?? 1;
$season = $_GET['season'] ?? 'Total';

$stmt = $conn->prepare("SELECT Team_ID, Team_Name, Short, Abbr FROM team WHERE Team_ID = :teamid;");
$stmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
$stmt->execute();

$allTeams = $conn->query("SELECT Team_ID, Team_Name FROM team ORDER BY Team_Name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($stmt->rowCount() > 0) {
    $teamInfo  = $stmt->fetch(PDO::FETCH_ASSOC);
    $teamname  = $teamInfo['Team_Name'];
    $teamShort = $teamInfo['Short'];
    $teamAbbr  = $teamInfo['Abbr'];
} else {
    $teamname  = "Team Not Found";
    $teamShort = "Team";
    $teamAbbr  = "TM";
}

// Fetch seasons this team has played in
$teamSeasons = [];
$seasonStmt = $conn->prepare("
    SELECT game.Season, MIN(game.Game_ID) AS first_game
    FROM team_statline
    INNER JOIN game ON team_statline.game_id = game.game_id
    WHERE team_statline.team_id = :teamid
    GROUP BY game.Season
    ORDER BY first_game ASC;
");
$seasonStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
$seasonStmt->execute();
while ($sRow = $seasonStmt->fetch(PDO::FETCH_ASSOC)) {
    $teamSeasons[] = $sRow["Season"];
}

require 'navbar.php';

if ($season === "Playoffs") {
    $season_clause = "AND game.week IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($season !== "Total") {
    $season_clause = "AND game.Season = :season";
} else {
    $season_clause = "";
}

// Fetch team's games & full team_statline numbers (Team + Opponent)
$gamesSql = "SELECT 
        game.game_id, game.season, game.week,
        t1.team_user, t1.score AS team_score,
        t1.rush AS t_rush, t1.pass AS t_pass, t1.`to` AS t_to, t1.sacked AS t_sacked,
        t1.rz_att AS t_rz_att, t1.rz_rd AS t_rz_td, t1.rz_fg AS t_rz_fg,
        (CAST(SUBSTRING_INDEX(t1.top, ':', 1) AS UNSIGNED) * 60 + CAST(SUBSTRING_INDEX(t1.top, ':', -1) AS UNSIGNED)) AS t_top_sec,
        t2.score AS opp_score,
        t2.rush AS o_rush, t2.pass AS o_pass, t2.`to` AS o_to, t2.sacked AS o_sacked,
        t2.rz_att AS o_rz_att, t2.rz_rd AS o_rz_td, t2.rz_fg AS o_rz_fg,
        (CAST(SUBSTRING_INDEX(t2.top, ':', 1) AS UNSIGNED) * 60 + CAST(SUBSTRING_INDEX(t2.top, ':', -1) AS UNSIGNED)) AS o_top_sec,
        CASE
            WHEN (t1.score > t2.score) THEN 'W'
            WHEN (t2.score > t1.score) THEN 'L'
            ELSE 'T'
        END AS result
    FROM team_statline t1
    JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
    JOIN game ON t1.game_id = game.game_id
    WHERE t1.team_id = :teamid $season_clause
    ORDER BY game.game_id ASC;";

$gamesStmt = $conn->prepare($gamesSql);
$gamesStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") {
    $gamesStmt->bindParam(':season', $season, PDO::PARAM_INT);
}
$gamesStmt->execute();
$games = $gamesStmt->fetchAll(PDO::FETCH_ASSOC);

$splits = [
    'overall' => ['w' => 0, 'l' => 0, 't' => 0],
    'shady'   => ['w' => 0, 'l' => 0, 't' => 0],
    'CPU'     => ['w' => 0, 'l' => 0, 't' => 0],
];

$tSum = ['pts' => 0, 'yds' => 0, 'rush' => 0, 'pass' => 0, 'to' => 0, 'top' => 0, 'sacked' => 0, 'rz_att' => 0, 'rz_td' => 0, 'rz_fg' => 0];
$oSum = ['pts' => 0, 'yds' => 0, 'rush' => 0, 'pass' => 0, 'to' => 0, 'top' => 0, 'sacked' => 0, 'rz_att' => 0, 'rz_td' => 0, 'rz_fg' => 0];

foreach ($games as $g) {
    $res = $g['result'];
    $usr = ($g['team_user'] === 'shady') ? 'shady' : 'CPU';

    if ($res === 'W') { $splits['overall']['w']++; $splits[$usr]['w']++; }
    elseif ($res === 'L') { $splits['overall']['l']++; $splits[$usr]['l']++; }
    else { $splits['overall']['t']++; $splits[$usr]['t']++; }

    $tSum['pts']    += (int)$g['team_score'];
    $tSum['rush']   += (int)$g['t_rush'];
    $tSum['pass']   += (int)$g['t_pass'];
    $tSum['yds']    += (int)$g['t_rush'] + (int)$g['t_pass'];
    $tSum['to']     += (int)$g['t_to'];
    $tSum['top']    += (int)$g['t_top_sec'];
    $tSum['sacked'] += (int)$g['t_sacked'];
    $tSum['rz_att'] += (int)$g['t_rz_att'];
    $tSum['rz_td']  += (int)$g['t_rz_td'];
    $tSum['rz_fg']  += (int)$g['t_rz_fg'];

    $oSum['pts']    += (int)$g['opp_score'];
    $oSum['rush']   += (int)$g['o_rush'];
    $oSum['pass']   += (int)$g['o_pass'];
    $oSum['yds']    += (int)$g['o_rush'] + (int)$g['o_pass'];
    $oSum['to']     += (int)$g['o_to'];
    $oSum['top']    += (int)$g['o_top_sec'];
    $oSum['sacked'] += (int)$g['o_sacked'];
    $oSum['rz_att'] += (int)$g['o_rz_att'];
    $oSum['rz_td']  += (int)$g['o_rz_td'];
    $oSum['rz_fg']  += (int)$g['o_rz_fg'];
}

$gp = count($games);

// Fetch total pass attempts & rush carries (for Team & Opponents) to compute exact Yards/Play
$attSql = "SELECT
            SUM(CASE WHEN ps.Team_ID = :tid1 THEN ps.Att ELSE 0 END) AS t_pass_att,
            SUM(CASE WHEN ps.Team_ID <> :tid2 THEN ps.Att ELSE 0 END) AS o_pass_att
           FROM pass_statline ps
           INNER JOIN game ON ps.Game_ID = game.game_id
           WHERE ps.Game_ID IN (SELECT game_id FROM team_statline WHERE team_id = :tid3) $season_clause";
$attStmt = $conn->prepare($attSql);
$attStmt->bindParam(':tid1', $teamid, PDO::PARAM_INT);
$attStmt->bindParam(':tid2', $teamid, PDO::PARAM_INT);
$attStmt->bindParam(':tid3', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $attStmt->bindParam(':season', $season, PDO::PARAM_INT);
$attStmt->execute();
$passAttRow = $attStmt->fetch(PDO::FETCH_ASSOC);

$rAttSql = "SELECT
             SUM(CASE WHEN rs.Team_ID = :tid1 THEN rs.Att ELSE 0 END) AS t_rush_att,
             SUM(CASE WHEN rs.Team_ID <> :tid2 THEN rs.Att ELSE 0 END) AS o_rush_att
            FROM rush_statline rs
            INNER JOIN game ON rs.Game_ID = game.game_id
            WHERE rs.Game_ID IN (SELECT game_id FROM team_statline WHERE team_id = :tid3) $season_clause";
$rAttStmt = $conn->prepare($rAttSql);
$rAttStmt->bindParam(':tid1', $teamid, PDO::PARAM_INT);
$rAttStmt->bindParam(':tid2', $teamid, PDO::PARAM_INT);
$rAttStmt->bindParam(':tid3', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $rAttStmt->bindParam(':season', $season, PDO::PARAM_INT);
$rAttStmt->execute();
$rushAttRow = $rAttStmt->fetch(PDO::FETCH_ASSOC);

$tPassPlays = (int)($passAttRow['t_pass_att'] ?? 0) + $tSum['sacked'];
$oPassPlays = (int)($passAttRow['o_pass_att'] ?? 0) + $oSum['sacked'];
$tRushPlays = (int)($rushAttRow['t_rush_att'] ?? 0);
$oRushPlays = (int)($rushAttRow['o_rush_att'] ?? 0);

function fmtReportTop($sec) {
    $sec = (int)round($sec);
    return sprintf('%d:%02d', floor($sec / 60), $sec % 60);
}

$gamesSeasonArg  = ($season === "Playoffs") ? "Total" : $season;
$gamesPhaseArg   = ($season === "Playoffs") ? "po" : "all";
$teamPlayerGames = getAllPlayersGames($conn, $gamesSeasonArg, $gamesPhaseArg);

$seasonLabel = ($season === 'Total') ? 'All-Time' : (($season === 'Playoffs') ? 'Playoffs' : $season);
?>

<div class="report-wrapper">

<?php
// Header & Record Splits Table
echo '<div class="report-header">';
echo '  <div>';
echo '    <div class="flex-row gap-large" style="flex-wrap: wrap;">';
echo '      <h1 style="margin:0;">' . htmlspecialchars($teamname) . ' (' . htmlspecialchars($teamAbbr) . ')</h1>';
echo '      <div class="no-print" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">';
echo '        <form method="get" action="teamReport.php" style="margin:0;">';
echo '          <input type="hidden" name="season" value="' . htmlspecialchars($season) . '">';
echo '          <select class="season-select" name="teamid" onchange="this.form.submit()">';
foreach ($allTeams as $tm) {
    $sel = ($tm['Team_ID'] == $teamid) ? 'selected' : '';
    echo '<option value="' . $tm['Team_ID'] . '" ' . $sel . '>' . htmlspecialchars($tm['Team_Name']) . '</option>';
}
echo '          </select>';
echo '        </form>';
seasonDropdownForm($teamSeasons, $season, 'teamid', $teamid, false, true, true);
echo '      </div>';
echo '    </div>';
echo '    <p style="margin: 6px 0 10px 0; font-size: 1rem;">';
echo '      <strong>Season:</strong> ' . htmlspecialchars($seasonLabel) . ' &nbsp;|&nbsp; ';
echo '      <strong>GP:</strong> ' . $gp;
echo '    </p>';
echo '    <div class="no-print" style="display:flex; gap:10px;">';
echo '      <button type="button" onclick="window.print()">Print Report</button>';
echo '      <a class="home" href="/api/teamPage.php?teamid=' . urlencode($teamid) . '&season=' . urlencode($season) . '">Standard View</a>';
echo '    </div>';
echo '  </div>';

echo '  <table class="splits-table">';
echo '    <thead><tr><th>Split</th><th>W</th><th>L</th><th>T</th><th>Pct.</th></tr></thead><tbody>';
foreach (['overall' => 'Overall', 'shady' => 'as shady', 'CPU' => 'as CPU'] as $k => $lbl) {
    $sp = $splits[$k];
    $spGp = $sp['w'] + $sp['l'] + $sp['t'];
    $spPct = $spGp > 0 ? ($sp['w'] + 0.5 * $sp['t']) / $spGp : 0;
    echo "<tr><td><strong>{$lbl}</strong></td><td>{$sp['w']}</td><td>{$sp['l']}</td><td>{$sp['t']}</td><td>" . sprintf('%.3f', $spPct) . "</td></tr>";
}
echo '    </tbody></table>';
echo '</div>';

// Team vs Opponent Per-Game & Per-Play Summary Table
if ($gp > 0) {
    $tRzScored = $tSum['rz_td'] + $tSum['rz_fg'];
    $oRzScored = $oSum['rz_td'] + $oSum['rz_fg'];
    $tRzPct = $tSum['rz_att'] > 0 ? round(($tSum['rz_td'] / $tSum['rz_att']) * 100) . '%' : '—';
    $oRzPct = $oSum['rz_att'] > 0 ? round(($oSum['rz_td'] / $oSum['rz_att']) * 100) . '%' : '—';

    $tYpr = $tRushPlays > 0 ? sprintf('%.1f', $tSum['rush'] / $tRushPlays) : '0.0';
    $oYpr = $oRushPlays > 0 ? sprintf('%.1f', $oSum['rush'] / $oRushPlays) : '0.0';
    $tYpp = $tPassPlays > 0 ? sprintf('%.1f', $tSum['pass'] / $tPassPlays) : '0.0';
    $oYpp = $oPassPlays > 0 ? sprintf('%.1f', $oSum['pass'] / $oPassPlays) : '0.0';

    echo '<table class="report-table">';
    echo '<thead>';
    echo '<tr><th></th><th colspan="6">Per Game</th><th colspan="2">Per Play</th><th colspan="2">Red Zone</th></tr>';
    echo '<tr><th>Team</th><th>Pts</th><th>Yds</th><th>Rush</th><th>Pass</th><th>TO</th><th>TOP</th><th>Rush</th><th>Pass</th><th>TD/Att</th><th>TD%</th></tr>';
    echo '</thead><tbody>';
    echo "<tr>
            <td><strong>" . htmlspecialchars($teamShort) . "</strong></td>
            <td>" . sprintf('%.1f', $tSum['pts'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $tSum['yds'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $tSum['rush'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $tSum['pass'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $tSum['to'] / $gp) . "</td>
            <td>" . fmtReportTop($tSum['top'] / $gp) . "</td>
            <td>{$tYpr}</td>
            <td>{$tYpp}</td>
            <td>{$tSum['rz_td']}/{$tSum['rz_att']}</td>
            <td>{$tRzPct}</td>
          </tr>";
    echo "<tr>
            <td><strong>Opponent</strong></td>
            <td>" . sprintf('%.1f', $oSum['pts'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $oSum['yds'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $oSum['rush'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $oSum['pass'] / $gp) . "</td>
            <td>" . sprintf('%.1f', $oSum['to'] / $gp) . "</td>
            <td>" . fmtReportTop($oSum['top'] / $gp) . "</td>
            <td>{$oYpr}</td>
            <td>{$oYpp}</td>
            <td>{$oSum['rz_td']}/{$oSum['rz_att']}</td>
            <td>{$oRzPct}</td>
          </tr>";
    echo '</tbody></table>';
}

// 1. PASSING TABLE
echo '<h3 class="report-section-title">Passing</h3>';
echo '<table class="report-table">';
echo '<thead><tr><th>Player</th><th>Pos</th><th>Team</th><th>Gms</th><th>Comp</th><th>Att</th><th>Yds</th><th>TD</th><th>INT</th><th>Comp%</th><th>Yds/Gm</th><th>Yds/Att</th><th>TD/INT</th></tr></thead><tbody>';

$pSql = "SELECT player.Player_Name, 
    GROUP_CONCAT(DISTINCT pos.Pos_Abbr SEPARATOR ', ') AS Poss,
    pass_statline.Player_ID,
    SUM(Comp) AS Comp, SUM(Att) AS Att, SUM(Yds) AS Yds, SUM(TD) AS TD, SUM(INTR) AS INTR
    FROM pass_statline
    INNER JOIN player ON pass_statline.Player_ID = player.Player_ID
    INNER JOIN pos ON pass_statline.Pos_ID = pos.Pos_ID
    INNER JOIN game ON pass_statline.Game_ID = game.Game_ID
    WHERE pass_statline.Team_ID = :teamid $season_clause
    GROUP BY pass_statline.Player_ID, player.Player_Name
    ORDER BY SUM(Yds) DESC;";

$pStmt = $conn->prepare($pSql);
$pStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $pStmt->bindParam(':season', $season, PDO::PARAM_INT);
$pStmt->execute();

if ($pStmt->rowCount() > 0) {
    $pTot = ['Comp' => 0, 'Att' => 0, 'Yds' => 0, 'TD' => 0, 'INTR' => 0];
    while ($row = $pStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = $row['Player_ID'];
        $gms = $teamPlayerGames[$pid] ?? 0;
        foreach ($pTot as $k => &$v) $v += (int)$row[$k];
        unset($v);

        $compPct = $row['Att'] > 0 ? sprintf('%.1f%%', ($row['Comp'] / $row['Att']) * 100) : '—';
        $ypg     = $gms > 0 ? sprintf('%.1f', $row['Yds'] / $gms) : '—';
        $ypa     = $row['Att'] > 0 ? sprintf('%.2f', $row['Yds'] / $row['Att']) : '—';
        $tdInt   = $row['INTR'] > 0 ? sprintf('%.2f', $row['TD'] / $row['INTR']) : '—';

        echo "<tr>
                <td class='link'><a class='leader' href='/api/playerPagePass.php?playerid={$pid}'>" . htmlspecialchars($row['Player_Name']) . "</a></td>
                <td>{$row['Poss']}</td>
                <td>{$teamAbbr}</td>
                <td>{$gms}</td>
                <td>{$row['Comp']}</td>
                <td>{$row['Att']}</td>
                <td>{$row['Yds']}</td>
                <td>{$row['TD']}</td>
                <td>{$row['INTR']}</td>
                <td>{$compPct}</td>
                <td>{$ypg}</td>
                <td>{$ypa}</td>
                <td>{$tdInt}</td>
              </tr>";
    }
    $totCompPct = $pTot['Att'] > 0 ? sprintf('%.1f%%', ($pTot['Comp'] / $pTot['Att']) * 100) : '—';
    $totYpg     = $gp > 0 ? sprintf('%.1f', $pTot['Yds'] / $gp) : '—';
    $totYpa     = $pTot['Att'] > 0 ? sprintf('%.2f', $pTot['Yds'] / $pTot['Att']) : '—';
    $totTdInt   = $pTot['INTR'] > 0 ? sprintf('%.2f', $pTot['TD'] / $pTot['INTR']) : '—';
    echo "<tr class='highlight'><td><strong>Team Total</strong></td><td></td><td>{$teamAbbr}</td><td>{$gp}</td><td>{$pTot['Comp']}</td><td>{$pTot['Att']}</td><td>{$pTot['Yds']}</td><td>{$pTot['TD']}</td><td>{$pTot['INTR']}</td><td>{$totCompPct}</td><td>{$totYpg}</td><td>{$totYpa}</td><td>{$totTdInt}</td></tr>";
} else {
    echo "<tr><td colspan='13'>0 results</td></tr>";
}
echo '</tbody></table>';

// 2. RUSHING TABLE
echo '<h3 class="report-section-title">Rushing</h3>';
echo '<table class="report-table">';
echo '<thead><tr><th>Player</th><th>Pos</th><th>Team</th><th>Gms</th><th>Att</th><th>Yds</th><th>TD</th><th>Y/C</th><th>Yds/Gm</th></tr></thead><tbody>';

$rSql = "SELECT player.Player_Name, GROUP_CONCAT(DISTINCT pos.Pos_Abbr SEPARATOR ', ') AS Poss,
    rush_statline.Player_ID,
    SUM(Att) AS Att, SUM(Yds) AS Yds, SUM(TD) AS TD
    FROM rush_statline
    INNER JOIN player ON rush_statline.Player_ID = player.Player_ID
    INNER JOIN pos ON rush_statline.Pos_ID = pos.Pos_ID
    INNER JOIN game ON rush_statline.Game_ID = game.Game_ID
    WHERE rush_statline.Team_ID = :teamid $season_clause
    GROUP BY rush_statline.Player_ID, player.Player_Name
    ORDER BY SUM(Yds) DESC;";

$rStmt = $conn->prepare($rSql);
$rStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $rStmt->bindParam(':season', $season, PDO::PARAM_INT);
$rStmt->execute();

if ($rStmt->rowCount() > 0) {
    $rTot = ['Att' => 0, 'Yds' => 0, 'TD' => 0];
    while ($row = $rStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = $row['Player_ID'];
        $gms = $teamPlayerGames[$pid] ?? 0;
        foreach ($rTot as $k => &$v) $v += (int)$row[$k];
        unset($v);

        $ypc = $row['Att'] > 0 ? sprintf('%.2f', $row['Yds'] / $row['Att']) : '—';
        $ypg = $gms > 0 ? sprintf('%.1f', $row['Yds'] / $gms) : '—';

        echo "<tr>
                <td class='link'><a class='leader' href='/api/playerPageRush.php?playerid={$pid}'>" . htmlspecialchars($row['Player_Name']) . "</a></td>
                <td>{$row['Poss']}</td>
                <td>{$teamAbbr}</td>
                <td>{$gms}</td>
                <td>{$row['Att']}</td>
                <td>{$row['Yds']}</td>
                <td>{$row['TD']}</td>
                <td>{$ypc}</td>
                <td>{$ypg}</td>
              </tr>";
    }
    $totYpc = $rTot['Att'] > 0 ? sprintf('%.2f', $rTot['Yds'] / $rTot['Att']) : '—';
    $totYpg = $gp > 0 ? sprintf('%.1f', $rTot['Yds'] / $gp) : '—';
    echo "<tr class='highlight'><td><strong>Team Total</strong></td><td></td><td>{$teamAbbr}</td><td>{$gp}</td><td>{$rTot['Att']}</td><td>{$rTot['Yds']}</td><td>{$rTot['TD']}</td><td>{$totYpc}</td><td>{$totYpg}</td></tr>";
} else {
    echo "<tr><td colspan='9'>0 results</td></tr>";
}
echo '</tbody></table>';

// 3. RECEIVING TABLE
echo '<h3 class="report-section-title">Receiving</h3>';
echo '<table class="report-table">';
echo '<thead><tr><th>Player</th><th>Pos</th><th>Team</th><th>Gms</th><th>Rec</th><th>Yds</th><th>TD</th><th>Y/C</th><th>Yds/Gm</th></tr></thead><tbody>';

$recSql = "SELECT player.Player_Name, GROUP_CONCAT(DISTINCT pos.Pos_Abbr SEPARATOR ', ') AS Poss,
    rec_statline.Player_ID,
    SUM(Rec) AS Rec, SUM(Yds) AS Yds, SUM(TD) AS TD
    FROM rec_statline
    INNER JOIN player ON rec_statline.Player_ID = player.Player_ID
    INNER JOIN pos ON rec_statline.Pos_ID = pos.Pos_ID
    INNER JOIN game ON rec_statline.Game_ID = game.Game_ID
    WHERE rec_statline.Team_ID = :teamid $season_clause
    GROUP BY rec_statline.Player_ID, player.Player_Name
    ORDER BY SUM(Yds) DESC;";

$recStmt = $conn->prepare($recSql);
$recStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $recStmt->bindParam(':season', $season, PDO::PARAM_INT);
$recStmt->execute();

if ($recStmt->rowCount() > 0) {
    $recTot = ['Rec' => 0, 'Yds' => 0, 'TD' => 0];
    while ($row = $recStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = $row['Player_ID'];
        $gms = $teamPlayerGames[$pid] ?? 0;
        foreach ($recTot as $k => &$v) $v += (int)$row[$k];
        unset($v);

        $ypc = $row['Rec'] > 0 ? sprintf('%.2f', $row['Yds'] / $row['Rec']) : '—';
        $ypg = $gms > 0 ? sprintf('%.1f', $row['Yds'] / $gms) : '—';

        echo "<tr>
                <td class='link'><a class='leader' href='/api/playerPageRec.php?playerid={$pid}'>" . htmlspecialchars($row['Player_Name']) . "</a></td>
                <td>{$row['Poss']}</td>
                <td>{$teamAbbr}</td>
                <td>{$gms}</td>
                <td>{$row['Rec']}</td>
                <td>{$row['Yds']}</td>
                <td>{$row['TD']}</td>
                <td>{$ypc}</td>
                <td>{$ypg}</td>
              </tr>";
    }
    $totYpc = $recTot['Rec'] > 0 ? sprintf('%.2f', $recTot['Yds'] / $recTot['Rec']) : '—';
    $totYpg = $gp > 0 ? sprintf('%.1f', $recTot['Yds'] / $gp) : '—';
    echo "<tr class='highlight'><td><strong>Team Total</strong></td><td></td><td>{$teamAbbr}</td><td>{$gp}</td><td>{$recTot['Rec']}</td><td>{$recTot['Yds']}</td><td>{$recTot['TD']}</td><td>{$totYpc}</td><td>{$totYpg}</td></tr>";
} else {
    echo "<tr><td colspan='9'>0 results</td></tr>";
}
echo '</tbody></table>';
// 4. DEFENSIVE TABLE (Zero values rendered blank just like your sheet)
echo '<h3 class="report-section-title">Defensive</h3>';
echo '<table class="report-table">';
echo '<thead><tr><th>Player</th><th>Pos</th><th>Team</th><th>Gms</th><th>Sack</th><th>INT</th><th>FF</th><th>FR</th><th>TD</th><th>TFL</th><th>PDEF</th></tr></thead><tbody>';

$dSql = "SELECT player.Player_Name, GROUP_CONCAT(DISTINCT pos.Pos_Abbr SEPARATOR ', ') AS Poss,
    def_statline.Player_ID,
    SUM(Sack) AS Sack, SUM(INTR) AS INTR, SUM(FF) AS FF, SUM(FR) AS FR,
    SUM(TD) AS TD, SUM(TFL) AS TFL, SUM(PDEF) AS PDEF
    FROM def_statline
    INNER JOIN player ON def_statline.Player_ID = player.Player_ID
    INNER JOIN pos ON def_statline.Pos_ID = pos.Pos_ID
    INNER JOIN game ON def_statline.Game_ID = game.Game_ID
    WHERE def_statline.Team_ID = :teamid $season_clause
    GROUP BY def_statline.Player_ID, player.Player_Name
    ORDER BY SUM(Sack) DESC, SUM(INTR) DESC, SUM(FF) DESC, SUM(FR) DESC, SUM(TD) DESC, SUM(TFL) DESC, SUM(PDEF) DESC;";

$dStmt = $conn->prepare($dSql);
$dStmt->bindParam(':teamid', $teamid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") $dStmt->bindParam(':season', $season, PDO::PARAM_INT);
$dStmt->execute();

if ($dStmt->rowCount() > 0) {
    $dTot = ['Sack' => 0, 'INTR' => 0, 'FF' => 0, 'FR' => 0, 'TD' => 0, 'TFL' => 0, 'PDEF' => 0];
    while ($row = $dStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = $row['Player_ID'];
        $gms = $teamPlayerGames[$pid] ?? 0;
        foreach ($dTot as $k => &$v) $v += (float)$row[$k];
        unset($v);

        $sackDisp = ((float)$row['Sack'] > 0) ? number_format((float)$row['Sack'], 1) : '';
        $intDisp  = ((int)$row['INTR'] > 0)   ? $row['INTR'] : '';
        $ffDisp   = ((int)$row['FF'] > 0)     ? $row['FF'] : '';
        $frDisp   = ((int)$row['FR'] > 0)     ? $row['FR'] : '';
        $tdDisp   = ((int)$row['TD'] > 0)     ? $row['TD'] : '';
        $tflDisp  = ((int)$row['TFL'] > 0)    ? $row['TFL'] : '';
        $pdefDisp = ((int)$row['PDEF'] > 0)   ? $row['PDEF'] : '';

        echo "<tr>";
        echo "<td class='link'><a class='leader' href='/api/playerPageDef.php?playerid={$pid}'>" . htmlspecialchars($row['Player_Name']) . "</a></td>";
        echo "<td>{$row['Poss']}</td>";
        echo "<td>{$teamAbbr}</td>";
        echo "<td>{$gms}</td>";
        echo "<td>{$sackDisp}</td>";
        echo "<td>{$intDisp}</td>";
        echo "<td>{$ffDisp}</td>";
        echo "<td>{$frDisp}</td>";
        echo "<td>{$tdDisp}</td>";
        echo "<td>{$tflDisp}</td>";
        echo "<td>{$pdefDisp}</td>";
        echo "</tr>";
    }
    echo "<tr class='highlight'>";
    echo "<td><strong>Team Total</strong></td><td></td><td>{$teamAbbr}</td><td>{$gp}</td>";
    echo "<td>" . number_format($dTot['Sack'], 1) . "</td>";
    echo "<td>{$dTot['INTR']}</td><td>{$dTot['FF']}</td><td>{$dTot['FR']}</td>";
    echo "<td>{$dTot['TD']}</td><td>{$dTot['TFL']}</td><td>{$dTot['PDEF']}</td>";
    echo "</tr>";
} else {
    echo "<tr><td colspan='11'>0 results</td></tr>";
}
echo '</tbody></table>';

$conn = null;
?>
</div>
</body>
</html>
