<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>Season Overview</title>
    <style>
        .overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(460px, 1fr));
            gap: 20px;
            max-width: 1150px;
            margin-top: 16px;
        }
        .overview-card {
            background: #ffffff;
            border: 1px solid #c8e6c9;
            border-radius: 8px;
            padding: 12px 14px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        }
        .overview-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            border-bottom: 2px solid #04AA6D;
            padding-bottom: 4px;
        }
        .overview-card-header h3 {
            margin: 0;
            color: #1b5e20;
        }
        .overview-card table {
            width: 100%;
            margin: 0;
        }
    </style>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$allSeasons = getSeasons($conn, 'game');
$defaultSeason = !empty($allSeasons) ? end($allSeasons) : '2014';

$season = $_GET['season'] ?? $defaultSeason;
if ($season === 'Total' || $season === '') {
    $season = $defaultSeason;
}
$scope = $_GET['scope'] ?? 'reg'; // 'reg' = Regular Season, 'all' = Include Playoffs

require 'navbar.php';

$weekFilterSql = ($scope === 'reg') ? " AND g.week NOT IN ('WC', 'DIV', 'CC', 'SB')" : "";

// 1. Season Banner Info (Check if Super Bowl was played, otherwise show latest week)
$sbStmt = $conn->prepare("
    SELECT g.game_id, g.game_date,
           tm1.Team_Name AS t1_name, ts1.score AS t1_score,
           tm2.Team_Name AS t2_name, ts2.score AS t2_score
    FROM game g
    JOIN team_statline ts1 ON g.game_id = ts1.game_id AND ts1.home_away = 'Away'
    JOIN team tm1 ON ts1.team_id = tm1.Team_ID
    JOIN team_statline ts2 ON g.game_id = ts2.game_id AND ts2.home_away = 'Home'
    JOIN team tm2 ON ts2.team_id = tm2.Team_ID
    WHERE g.season = :season AND g.week = 'SB'
    LIMIT 1
");
$sbStmt->execute([':season' => $season]);
$sbGame = $sbStmt->fetch(PDO::FETCH_ASSOC);

$progStmt = $conn->prepare("SELECT COUNT(*) AS total_games, MAX(game_id) AS last_gid FROM game WHERE season = :season");
$progStmt->execute([':season' => $season]);
$prog = $progStmt->fetch(PDO::FETCH_ASSOC);

$allGames = getAllPlayersGames($conn, $season, $scope);

// Helper to fetch Top 5 players for any stat
function getTop5Players($conn, $table, $orderCol, $extraColsSql, $playerPage, $season, $weekFilterSql) {
    $sql = "SELECT 
                p.Player_ID, p.Player_Name,
                GROUP_CONCAT(DISTINCT tm.Abbr SEPARATOR '/') AS team,
                $extraColsSql
            FROM $table s
            INNER JOIN player p ON s.Player_ID = p.Player_ID
            INNER JOIN team tm ON s.Team_ID = tm.Team_ID
            INNER JOIN game g ON s.Game_ID = g.Game_ID
            WHERE g.season = :season $weekFilterSql
            GROUP BY p.Player_ID, p.Player_Name
            HAVING $orderCol > 0
            ORDER BY $orderCol DESC, p.Player_Name ASC
            LIMIT 5";
    $stmt = $conn->prepare($sql);
    $stmt->execute([':season' => $season]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$topPass = getTop5Players($conn, 'pass_statline', 'Yds',  'SUM(Yds) AS Yds, SUM(TD) AS TD, SUM(INTR) AS INTR', 'playerPagePass.php', $season, $weekFilterSql);
$topRush = getTop5Players($conn, 'rush_statline', 'Yds',  'SUM(Yds) AS Yds, SUM(TD) AS TD, SUM(Att) AS Att',   'playerPageRush.php', $season, $weekFilterSql);
$topRec  = getTop5Players($conn, 'rec_statline',  'Yds',  'SUM(Yds) AS Yds, SUM(Rec) AS Rec, SUM(TD) AS TD',   'playerPageRec.php',  $season, $weekFilterSql);
$topSack = getTop5Players($conn, 'def_statline',  'Sack', 'SUM(Sack) AS Sack, SUM(TFL) AS TFL',                'playerPageDef.php',  $season, $weekFilterSql);
$topInt  = getTop5Players($conn, 'def_statline',  'INTR', 'SUM(INTR) AS INTR, SUM(PDEF) AS PDEF, SUM(TD) AS TD','playerPageDef.php', $season, $weekFilterSql);
$topTfl  = getTop5Players($conn, 'def_statline',  'TFL',  'SUM(TFL) AS TFL, SUM(Sack) AS Sack',                'playerPageDef.php',  $season, $weekFilterSql);

// Top 5 Teams for this season
$teamSql = "SELECT 
                tm.Team_ID, tm.Team_Name, tm.Abbr,
                SUM(CASE WHEN t1.score > t2.score THEN 1 ELSE 0 END) AS w,
                SUM(CASE WHEN t1.score < t2.score THEN 1 ELSE 0 END) AS l,
                SUM(CASE WHEN t1.score = t2.score THEN 1 ELSE 0 END) AS t,
                SUM(t1.score) - SUM(t2.score) AS diff
            FROM team_statline t1
            INNER JOIN team_statline t2 ON t1.game_id = t2.game_id AND t1.team_id <> t2.team_id
            INNER JOIN game g ON t1.game_id = g.game_id
            INNER JOIN team tm ON t1.team_id = tm.Team_ID
            WHERE g.season = :season $weekFilterSql
            GROUP BY tm.Team_ID, tm.Team_Name, tm.Abbr";
$tStmt = $conn->prepare($teamSql);
$tStmt->execute([':season' => $season]);
$topTeams = $tStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($topTeams as &$tm) {
    $gp = $tm['w'] + $tm['l'] + $tm['t'];
    $tm['pct'] = ($gp > 0) ? ($tm['w'] + 0.5 * $tm['t']) / $gp : 0;
}
unset($tm);

usort($topTeams, function($a, $b) {
    if (abs($b['pct'] - $a['pct']) > 0.00001) return ($b['pct'] > $a['pct']) ? 1 : -1;
    return $b['diff'] - $a['diff'];
});
$topTeams = array_slice($topTeams, 0, 5);

$regUrl = "seasonOverview.php?season=" . urlencode($season) . "&scope=reg";
$allUrl = "seasonOverview.php?season=" . urlencode($season) . "&scope=all";
?>

<div class="flex-row" id="table-header-bar">
    <h1><?php echo htmlspecialchars($season); ?> Season Overview</h1>

    <form method="get" action="seasonOverview.php">
        <input type="hidden" name="scope" value="<?php echo htmlspecialchars($scope); ?>">
        <select class="season-select" name="season" onchange="this.form.submit()">
            <?php foreach ($allSeasons as $yr): ?>
                <option value="<?php echo $yr; ?>" <?php if ($season == $yr) echo 'selected'; ?>>
                    <?php echo $yr; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <div style="display:flex; gap:6px;">
        <a class="stat-tab <?php echo ($scope === 'reg') ? 'active' : ''; ?>" href="<?php echo $regUrl; ?>">Regular Season</a>
        <a class="stat-tab <?php echo ($scope === 'all') ? 'active' : ''; ?>" href="<?php echo $allUrl; ?>">Include Playoffs</a>
    </div>
</div>

<!-- Season Status / Champion Banner -->
<div style="background:#e8f5e9; border:1px solid #a5d6a7; border-radius:8px; padding:10px 14px; max-width:1150px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div>
        <?php if ($sbGame): ?>
            <?php
            $champ = ($sbGame['t1_score'] > $sbGame['t2_score']) ? $sbGame['t1_name'] : $sbGame['t2_name'];
            ?>
            <strong>Super Bowl Champion:</strong> <?php echo htmlspecialchars($champ); ?>
            (<?php echo "{$sbGame['t1_name']} {$sbGame['t1_score']}, {$sbGame['t2_name']} {$sbGame['t2_score']}"; ?>)
            — <a class="leader" href="/api/gamePage.php?gameid=<?php echo $sbGame['game_id']; ?>">Box Score</a>
        <?php else: ?>
            <strong>Season Status:</strong> In Progress (<?php echo (int)$prog['total_games']; ?> games logged)
        <?php endif; ?>
    </div>
    <div style="font-size:0.9rem;">
        <a class="leader" href="/api/scoreboard.php?season=<?php echo urlencode($season); ?>">Scores</a> &nbsp;|&nbsp;
        <a class="leader" href="/api/bracket.php?season=<?php echo urlencode($season); ?>">Playoff Bracket</a> &nbsp;|&nbsp;
        <a class="leader" href="/api/standings.php?season=<?php echo urlencode($season); ?>">Full Standings</a>
    </div>
</div>

<div class="overview-grid">

    <!-- 1. PASSING YARDS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Passing Yards</h3>
            <a class="leader" href="/api/leadersPass.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>Yds</th><th>TD</th><th>INT</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topPass as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPagePass.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>" . number_format($r['Yds']) . "</strong></td>
                            <td>{$r['TD']}</td>
                            <td>{$r['INTR']}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 2. RUSHING YARDS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Rushing Yards</h3>
            <a class="leader" href="/api/leadersRush.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>Yds</th><th>Att</th><th>TD</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topRush as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPageRush.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>" . number_format($r['Yds']) . "</strong></td>
                            <td>{$r['Att']}</td>
                            <td>{$r['TD']}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 3. RECEIVING YARDS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Receiving Yards</h3>
            <a class="leader" href="/api/leadersRec.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>Yds</th><th>Rec</th><th>TD</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topRec as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPageRec.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>" . number_format($r['Yds']) . "</strong></td>
                            <td>{$r['Rec']}</td>
                            <td>{$r['TD']}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 4. SACKS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Sacks</h3>
            <a class="leader" href="/api/leadersDef.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>Sacks</th><th>TFL</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topSack as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPageDef.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>" . number_format($r['Sack'], 1) . "</strong></td>
                            <td>{$r['TFL']}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 5. INTERCEPTIONS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Interceptions</h3>
            <a class="leader" href="/api/leadersDef.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>INT</th><th>PDEF</th><th>TD</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topInt as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPageDef.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>{$r['INTR']}</strong></td>
                            <td>{$r['PDEF']}</td>
                            <td>{$r['TD']}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 6. TACKLES FOR LOSS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Tackles for Loss</h3>
            <a class="leader" href="/api/leadersDef.php?season=<?php echo urlencode($season); ?>">Full Leaders →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Player</th><th>Team</th><th>GP</th><th>TFL</th><th>Sacks</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topTfl as $r) {
                    $gp = $allGames[$r['Player_ID']] ?? 0;
                    $pUrl = "/api/playerPageDef.php?playerid={$r['Player_ID']}&season=" . urlencode($season);
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a></td>
                            <td>{$r['team']}</td>
                            <td>{$gp}</td>
                            <td><strong>{$r['TFL']}</strong></td>
                            <td>" . number_format($r['Sack'], 1) . "</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- 7. TOP TEAMS -->
    <div class="overview-card">
        <div class="overview-card-header">
            <h3>Top Teams</h3>
            <a class="leader" href="/api/standings.php?season=<?php echo urlencode($season); ?>">Full Standings →</a>
        </div>
        <table>
            <thead><tr><th>#</th><th>Team</th><th>Record</th><th>Win%</th><th>Diff</th></tr></thead>
            <tbody>
                <?php
                $rk = 1;
                foreach ($topTeams as $tm) {
                    $tUrl = "/api/teamPage.php?teamid={$tm['Team_ID']}&season=" . urlencode($season);
                    $rec  = "{$tm['w']}-{$tm['l']}" . ($tm['t'] > 0 ? "-{$tm['t']}" : "");
                    $diff = ($tm['diff'] > 0) ? "+" . $tm['diff'] : $tm['diff'];
                    echo "<tr>
                            <td>{$rk}</td>
                            <td class='link'><a class='leader' href='{$tUrl}'>" . htmlspecialchars($tm['Team_Name']) . "</a></td>
                            <td>{$rec}</td>
                            <td>" . sprintf('%.3f', $tm['pct']) . "</td>
                            <td>{$diff}</td>
                          </tr>";
                    $rk++;
                }
                ?>
            </tbody>
        </table>
    </div>

</div>

<?php $conn = null; ?>
</body>
</html>
