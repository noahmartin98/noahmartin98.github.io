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
<title>Single Game Stats - Passing</title>
</head>

<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$season = $_GET['season'] ?? 'Total';
$phase  = $_GET['phase']  ?? 'all';
$user   = $_GET['user']   ?? 'all';

require 'navbar.php';

renderLeadersHeader($conn, 'Team Game Stats', 'game', $season, $phase, $user);
?>

<table id="leaders">
    <thead>
        <tr>
            <th>Rank</th>
            <th>Season</th>
            <th>Week</th>
            <th>Date</th>
            <th>User</th>
            <th>OT</th>
            <th>Team</th>
            <th>Opp</th>
            <th>Pts</th>
            <th>Opp Pts</th>
            <th>Tot Yds</th>
            <th>Pass</th>
            <th>Rush</th>
            <th>1st</th>
            <th>3rd Down</th>
            <th>Red Zone</th>
            <th>Sacks</th>
            <th>Takeaways</th>
            <th>Giveaways</th>
            <th>Pen-Yds</th>
            <th>TOP</th>
        </tr>
    </thead>
    <tbody>

<?php
list($where_clause, $params) = buildLeadersFilter($season, $phase, 'g', $user, 't1');

$sql = "SELECT 
            g.game_id, g.season, g.week, g.game_date, g.ot,
            tm1.Team_ID AS team_id, tm1.Short AS team_short,
            tm2.Abbr AS opp,
            t1.home_away, t1.team_user,
            t1.score AS pts, t2.score AS opp_pts,
            t1.rush, t1.pass, t1.firsts,
            t1.conv3, t1.att3,
            t1.rz_att, t1.rz_rd,
            t2.sacked AS sacks,
            t2.`to` AS takeaways,
            t1.`to` AS giveaways,
            t1.penalties, t1.pen_yds,
            t1.top
        FROM team_statline t1
        INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
        INNER JOIN game g ON t1.game_id = g.game_id
        INNER JOIN team tm1 ON t1.team_id = tm1.Team_ID
        INNER JOIN team tm2 ON t2.team_id = tm2.Team_ID
        $where_clause
        ORDER BY t1.score DESC, (t1.rush + t1.pass) DESC;";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

if ($stmt->rowCount() > 0) {
    $cur_rank = 1;
    $seasonParam = ($season !== 'Total') ? "&season=" . urlencode($season) : "";

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $gameid  = $row['game_id'];
        $teamid  = $row['team_id'];
        $totYds  = (int)$row['rush'] + (int)$row['pass'];
        $oppStr  = ($row['home_away'] === 'Away' ? '@ ' : 'vs ') . $row['opp'];

        $thirdPct = ($row['att3'] > 0) ? ($row['conv3'] / $row['att3']) : -1;
        $thirdStr = "{$row['conv3']}/{$row['att3']}";

        $rzPct = ($row['rz_att'] > 0) ? ($row['rz_rd'] / $row['rz_att']) : -1;
        $rzStr = "{$row['rz_rd']}/{$row['rz_att']}";

        $penStr = "{$row['penalties']}-{$row['pen_yds']}";

        echo "<tr>";
        echo "<td>{$cur_rank}</td>";
        echo "<td>{$row['season']}</td>";
        echo "<td class='link'><a class='leader' href='/api/gamePage.php?gameid={$gameid}'>{$row['week']}</a></td>";
        echo "<td>{$row['game_date']}</td>";
        echo "<td>{$row['team_user']}</td>";
        echo "<td>{$row['ot']}</td>";
        echo "<td class='link'><a class='leader' href='/api/teamPage.php?teamid={$teamid}{$seasonParam}'>" . htmlspecialchars($row['team_short']) . "</a></td>";
        echo "<td>{$oppStr}</td>";
        echo "<td>{$row['pts']}</td>";
        echo "<td>{$row['opp_pts']}</td>";
        echo "<td>{$totYds}</td>";
        echo "<td>{$row['pass']}</td>";
        echo "<td>{$row['rush']}</td>";
        echo "<td>{$row['firsts']}</td>";
        echo "<td data-order='{$thirdPct}'>{$thirdStr}</td>";
        echo "<td data-order='{$rzPct}'>{$rzStr}</td>";
        echo "<td>{$row['sacks']}</td>";
        echo "<td>{$row['takeaways']}</td>";
        echo "<td>{$row['giveaways']}</td>";
        echo "<td data-order='{$row['pen_yds']}'>{$penStr}</td>";
        echo "<td>{$row['top']}</td>";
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
