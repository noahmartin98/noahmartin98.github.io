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
<title>Single Game Stats - Defense</title>
</head>

<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$season = $_GET['season'] ?? 'Total';
$phase  = $_GET['phase']  ?? 'all';

require 'navbar.php';

renderLeadersHeader($conn, 'Combined Game Stats', 'game', $season, $phase);
?>

<table id="leaders">
    <thead>
        <tr>
            <th>Rank</th>
            <th>Season</th>
            <th>Week</th>
            <th>Date</th>
            <th>OT</th>
            <th>Away</th>
            <th>Score</th>
            <th>Home</th>
            <th>Tot Pts</th>
            <th>Margin</th>
            <th>Tot Yds</th>
            <th>Pass Yds</th>
            <th>Rush Yds</th>
            <th>1st Downs</th>
            <th>Turnovers</th>
            <th>Sacks</th>
            <th>Pen-Yds</th>
        </tr>
    </thead>
    <tbody>

<?php
list($where_clause, $params) = buildLeadersFilter($season, $phase, 'g');

$sql = "SELECT 
            g.game_id, g.season, g.week, g.game_date, g.ot,
            tm1.Team_ID AS away_id, tm1.Short AS away_short, t1.score AS away_score, t1.team_user AS away_user,
            tm2.Team_ID AS home_id, tm2.Short AS home_short, t2.score AS home_score, t2.team_user AS home_user,
            (t1.score + t2.score) AS tot_pts,
            ABS(t1.score - t2.score) AS margin,
            (t1.rush + t1.pass + t2.rush + t2.pass) AS tot_yds,
            (t1.pass + t2.pass) AS pass_yds,
            (t1.rush + t2.rush) AS rush_yds,
            (t1.firsts + t2.firsts) AS firsts,
            (t1.`to` + t2.`to`) AS turnovers,
            (t1.sacked + t2.sacked) AS sacks,
            (t1.penalties + t2.penalties) AS penalties,
            (t1.pen_yds + t2.pen_yds) AS pen_yds
        FROM game g
        INNER JOIN team_statline t1 ON g.game_id = t1.game_id AND t1.home_away = 'Away'
        INNER JOIN team_statline t2 ON g.game_id = t2.game_id AND t2.home_away = 'Home'
        INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
        INNER JOIN team tm2 ON t2.team_id = tm2.Team_ID
        $where_clause
        ORDER BY tot_pts DESC, tot_yds DESC;";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

if ($stmt->rowCount() > 0) {
    $cur_rank = 1;
    $seasonParam = ($season !== 'Total') ? "&season=" . urlencode($season) : "";

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $gameid   = $row['game_id'];
        $awayUrl  = "/api/teamPage.php?teamid={$row['away_id']}{$seasonParam}";
        $homeUrl  = "/api/teamPage.php?teamid={$row['home_id']}{$seasonParam}";
        $scoreStr = "{$row['away_score']}–{$row['home_score']}";
        $penStr   = "{$row['penalties']}-{$row['pen_yds']}";

        // Subtle tag if shady played in the game
        $awayTag = ($row['away_user'] !== 'CPU') ? " ({$row['away_user']})" : "";
        $homeTag = ($row['home_user'] !== 'CPU') ? " ({$row['home_user']})" : "";

        echo "<tr>";
        echo "<td>{$cur_rank}</td>";
        echo "<td>{$row['season']}</td>";
        echo "<td class='link'><a class='leader' href='/api/gamePage.php?gameid={$gameid}'>{$row['week']}</a></td>";
        echo "<td>{$row['game_date']}</td>";
        echo "<td>{$row['ot']}</td>";
        echo "<td class='link'><a class='leader' href='{$awayUrl}'>" . htmlspecialchars($row['away_short']) . "</a>{$awayTag}</td>";
        echo "<td class='link' data-order='{$row['tot_pts']}'><a class='leader' href='/api/gamePage.php?gameid={$gameid}'>{$scoreStr}</a></td>";
        echo "<td class='link'><a class='leader' href='{$homeUrl}'>" . htmlspecialchars($row['home_short']) . "</a>{$homeTag}</td>";
        echo "<td>{$row['tot_pts']}</td>";
        echo "<td>{$row['margin']}</td>";
        echo "<td>{$row['tot_yds']}</td>";
        echo "<td>{$row['pass_yds']}</td>";
        echo "<td>{$row['rush_yds']}</td>";
        echo "<td>{$row['firsts']}</td>";
        echo "<td>{$row['turnovers']}</td>";
        echo "<td>{$row['sacks']}</td>";
        echo "<td data-order='{$row['pen_yds']}'>{$penStr}</td>";
        echo "</tr>";
        $cur_rank++;
    }
}

$conn = null;
?>
    </tbody>
</table>

</body>
</html>
