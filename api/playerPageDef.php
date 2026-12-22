<!DOCTYPE html>
<html>
<head>
<link rel="stylesheet" href="../mystyle.css">
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';
require 'navbar.php';

$season = $_GET['season'] ?? 'Total';
$playerid = $_GET['playerid'] ?? null;
$playername = getPlayerName($conn, $playerid);
?>

<div class="flex-row margin-top-small gap-large">
    <h1><?php echo $playername?></h1>
    <h3>Career</h3>
    <?php renderPlayerStatTabs($conn, $playerid, 'def', $season); ?>
</div>

    <table class="player-years-pass">
        <tr>
            <th>Season</th>
            <th>Team</th>
            <th>Gms</th>
            <th>Sack</th>
            <th>INT</th>
            <th>FF</th>
            <th>FR</th>
            <th>TD</th>
            <th>TFL</th>
            <th>PDEF</th>
        </tr>

<?php
$seasonGames = getPlayerSeasonGames($conn, $playerid);

// Pure sums only — Gms comes from getPlayerSeasonGames()!
$sql = "SELECT game.season, MIN(game.Game_ID) AS first_game,
            GROUP_CONCAT(DISTINCT team.Abbr SEPARATOR ', ') AS Teams,
            SUM(Sack) AS Sack, SUM(INTR) AS INTR, SUM(FF) AS FF, SUM(FR) AS FR, SUM(TD) AS TD,
            SUM(TFL) AS TFL, SUM(PDEF) AS PDEF
        FROM def_statline
        INNER JOIN game ON def_statline.Game_ID = game.Game_ID
        INNER JOIN team ON def_statline.Team_ID = team.Team_ID
        WHERE Player_ID = :playerid
        GROUP BY game.Season
        ORDER BY game.Season ASC;";

$stmt = $conn->prepare($sql);
$stmt->bindParam(':playerid', $playerid, PDO::PARAM_INT);
$stmt->execute();

$playerSeasons = [];
$tot = ['Gms' => 0, 'Sack' => 0, 'INTR' => 0, 'FF' => 0, 'FR' => 0, 'TD' => 0, 'TFL' => 0, 'PDEF' => 0];

if ($stmt->rowCount() > 0) {
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $yr  = $row["season"];
        $gms = $seasonGames[$yr] ?? 0;

        $playerSeasons[$row["first_game"]] = $yr;
        $tot['Gms'] += $gms;
        foreach (['Sack', 'INTR', 'FF', 'FR', 'TD', 'TFL', 'PDEF'] as $key) {
            $tot[$key] += $row[$key];
        }

        echo "<tr>";
        echo "<td>". $yr ."</td>";
        echo "<td>". $row["Teams"] ."</td>";
        echo "<td>". $gms ."</td>";
        echo "<td>". $row["Sack"] ."</td>";
        echo "<td>". $row["INTR"] ."</td>";
        echo "<td>". $row["FF"] ."</td>";
        echo "<td>". $row["FR"] ."</td>";
        echo "<td>". $row["TD"] ."</td>";
        echo "<td>". $row["TFL"] ."</td>";
        echo "<td>". $row["PDEF"] ."</td>";
        echo "</tr>";
    }
    ksort($playerSeasons);

    // Career Total Row
    echo "<tr class='highlight'>";
    echo "<td>Total</td>";
    echo "<td></td>";
    echo "<td>". $tot['Gms'] ."</td>";
    echo "<td>". sprintf('%.1f', $tot['Sack']) ."</td>"; // Formats as 0.0
    echo "<td>". $tot['INTR'] ."</td>";
    echo "<td>". $tot['FF'] ."</td>";
    echo "<td>". $tot['FR'] ."</td>";
    echo "<td>". $tot['TD'] ."</td>";
    echo "<td>". $tot['TFL'] ."</td>";
    echo "<td>". $tot['PDEF'] ."</td>";
    echo "</tr>";
} else {
    echo "0 results";
}
?>

    </table>

<div class="flex-row margin-top-large">
    <h3>Game Log</h3>
    <?php seasonDropdownForm($playerSeasons, $season, 'playerid', $playerid, true, true, true); ?>
</div>

    <table class="player">
        <tr>
            <th>Season</th>
            <th>Team</th>
            <th>Week</th>
            <th>Date</th>
            <th>User</th>
            <th></th>
            <th>Opp</th>
            <th>Sack</th>
            <th>INT</th>
            <th>FF</th>
            <th>FR</th>
            <th>TD</th>
            <th>TFL</th>
            <th>PDEF</th>
        </tr>


<?php

if ($season === "Playoffs") {
    $where_clause = "AND game.week IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($season !== "Total") {
    $where_clause = "AND game.Season = :season";
} else {
    $where_clause = "";
}

$sql = "SELECT game.season, tm.Abbr AS Tm, game.week, game.game_date, t1.team_user, 
        CASE
            WHEN (t1.home_away = 'Home')
                THEN 'vs.'
            WHEN (t1.home_away = 'Away')
                THEN '@'
            ELSE ''
        END AS loc,
    opp.Abbr AS Opp, Sack, INTR, FF, FR, TD, TFL, PDEF
    FROM def_statline
    INNER JOIN game ON def_statline.game_id = game.game_id
    JOIN team_statline t1
        ON t1.game_id = def_statline.game_id
        AND t1.team_id = def_statline.team_id
    JOIN team_statline t2
        ON t2.game_id = def_statline.game_id
        AND t2.team_id <> def_statline.team_id
    JOIN team tm ON t1.team_id = tm.team_id
    JOIN team opp ON t2.team_id = opp.team_id
    WHERE Player_ID = :playerid $where_clause
    ORDER BY game.Game_ID ASC;";

$stmt = $conn->prepare($sql);
$stmt->bindParam(':playerid', $playerid, PDO::PARAM_INT);
if ($season !== "Total" && $season !== "Playoffs") {
    $stmt->bindParam(':season', $season, PDO::PARAM_INT);
}
$stmt->execute();

if ($stmt->rowCount() > 0) {
    // output data of each row
    $cur_rank = 1;
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>". $row["season"]."</td>";
        echo "<td>". $row["Tm"]."</td>";
        echo "<td>". $row["week"]."</td>";
        echo "<td>". $row["game_date"]."</td>";
        echo "<td>". $row["team_user"]."</td>";
        echo "<td>". $row["loc"]."</td>";
        echo "<td>". $row["Opp"]."</td>";
        echo "<td>". $row["Sack"]."</td>";
        echo "<td>". $row["INTR"]."</td>";
        echo "<td>". $row["FF"]."</td>";
        echo "<td>". $row["FR"]."</td>";
        echo "<td>". $row["TD"]."</td>";
        echo "<td>". $row["TFL"]."</td>";
        echo "<td>". $row["PDEF"]."</td>";
        echo "</tr>";
        $cur_rank++;
    }
} else {
    $emptyMsg = ($season === 'Playoffs') ? "No playoff games recorded." : "0 results";
    echo "<tr><td colspan='14' style='text-align:center; padding:12px;'>{$emptyMsg}</td></tr>";
}

$conn = null;
?>

  </table>  




</body>
</html>
