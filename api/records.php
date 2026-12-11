<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>League Record Book</title>
</head>
<body>

<?php
require 'databaseConnect.php';
require 'functions.php';

$userFilter  = $_GET['user']  ?? 'all'; // 'all', 'shady', 'CPU'
$phaseFilter = $_GET['phase'] ?? 'all'; // 'all', 'reg', 'po'

require 'navbar.php';

// Build dynamic WHERE conditions and PDO parameters
$conditions = [];
$params = [];

if ($userFilter === 'shady') {
    $conditions[] = "ts.team_user = :user";
    $params[':user'] = 'shady';
} elseif ($userFilter === 'CPU') {
    $conditions[] = "ts.team_user = :user";
    $params[':user'] = 'CPU';
}

if ($phaseFilter === 'reg') {
    $conditions[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
} elseif ($phaseFilter === 'po') {
    $conditions[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
}

$whereSql = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Helper to build toggle URLs preserving both filters
function buildFilterUrl($user, $phase) {
    return "records.php?user=" . urlencode($user) . "&phase=" . urlencode($phase);
}

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows) || (float)$rows[0]['val'] <= 0) {
        return "—";
    }

    $topVal = (float)$rows[0]['val'];
    $formattedVal = $isDecimal ? number_format($topVal, 1) : number_format($topVal);

    // Collect every row tied at the #1 value
    $ties = [];
    foreach ($rows as $r) {
        if (abs((float)$r['val'] - $topVal) < 0.0001) {
            $pUrl = "/api/{$playerPage}?playerid=" . urlencode($r['Player_ID']);
            $playerLink = "<a class='leader' href='{$pUrl}'>" . htmlspecialchars($r['Player_Name']) . "</a>";

            if ($scope === 'game') {
                $gUrl = "/api/gamePage.php?gameid=" . urlencode($r['game_id']);
                $meta = "{$r['team']}, <a class='leader' href='{$gUrl}'>{$r['season']} {$r['week']}</a>";
            } elseif ($scope === 'season') {
                $meta = "{$r['team']}, {$r['season']}";
            } else {
                $meta = "{$r['team']}";
            }

            $ties[] = "{$playerLink} <span style='font-size:0.85em; color:#555;'>({$meta})</span>";
        } else {
            break;
        }
    }

    $tieBadge = (count($ties) > 1) ? " <span style='font-size:0.8em; color:#1b5e20;'>(" . count($ties) . "-way tie)</span>" : "";
    return "<strong>{$formattedVal}</strong>{$tieBadge}<br>" . implode("<br>", $ties);
}

// Define all record book sections and stat rows
$sections = [
    [
        'title'       => 'Passing Records',
        'table'       => 'pass_statline',
        'playerPage'  => 'playerPagePass.php',
        'gameLink'    => '/api/allRecordsPass.php',
        'seasonLink'  => '/api/leadersPass.php',
        'stats'       => [
            ['label' => 'Passing Yards',      'col' => 'Yds',  'dec' => false],
            ['label' => 'Passing Touchdowns', 'col' => 'TD',   'dec' => false],
            ['label' => 'Completions',        'col' => 'Comp', 'dec' => false],
            ['label' => 'Pass Attempts',      'col' => 'Att',  'dec' => false],
            ['label' => 'Interceptions',      'col' => 'INTR', 'dec' => false],
        ]
    ],
    [
        'title'       => 'Rushing Records',
        'table'       => 'rush_statline',
        'playerPage'  => 'playerPageRush.php',
        'gameLink'    => '/api/allRecordsRush.php',
        'seasonLink'  => '/api/leadersRush.php',
        'stats'       => [
            ['label' => 'Rushing Yards',      'col' => 'Yds', 'dec' => false],
            ['label' => 'Rushing Touchdowns', 'col' => 'TD',  'dec' => false],
            ['label' => 'Rush Attempts',      'col' => 'Att', 'dec' => false],
        ]
    ],
    [
        'title'       => 'Receiving Records',
        'table'       => 'rec_statline',
        'playerPage'  => 'playerPageRec.php',
        'gameLink'    => '/api/allRecordsRec.php',
        'seasonLink'  => '/api/leadersRec.php',
        'stats'       => [
            ['label' => 'Receiving Yards',      'col' => 'Yds', 'dec' => false],
            ['label' => 'Receiving Touchdowns', 'col' => 'TD',  'dec' => false],
            ['label' => 'Receptions',           'col' => 'Rec', 'dec' => false],
        ]
    ],
    [
        'title'       => 'Defensive Records',
        'table'       => 'def_statline',
        'playerPage'  => 'playerPageDef.php',
        'gameLink'    => '/api/allRecordsDef.php',
        'seasonLink'  => '/api/leadersDef.php',
        'stats'       => [
            ['label' => 'Sacks',               'col' => 'Sack', 'dec' => true],
            ['label' => 'Interceptions',       'col' => 'INTR', 'dec' => false],
            ['label' => 'Tackles for Loss',    'col' => 'TFL',  'dec' => false],
            ['label' => 'Pass Deflections',    'col' => 'PDEF', 'dec' => false],
            ['label' => 'Forced Fumbles',      'col' => 'FF',   'dec' => false],
            ['label' => 'Fumble Recoveries',   'col' => 'FR',   'dec' => false],
            ['label' => 'Defensive TDs',       'col' => 'TD',   'dec' => false],
        ]
    ]
];
?>

<h1>League Record Book</h1>

<!-- Filter Controls -->
<div class="flex-row" style="margin-top: 10px; margin-bottom: 18px; flex-wrap: wrap; gap: 20px;">
    <div style="display:flex; align-items:center; gap:6px;">
        <strong>User:</strong>
        <a class="stat-tab <?php echo ($userFilter === 'all') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl('all', $phaseFilter); ?>">Both</a>
        <a class="stat-tab <?php echo ($userFilter === 'shady') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl('shady', $phaseFilter); ?>">shady</a>
        <a class="stat-tab <?php echo ($userFilter === 'CPU') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl('CPU', $phaseFilter); ?>">CPU</a>
    </div>

    <div style="display:flex; align-items:center; gap:6px;">
        <strong>Games:</strong>
        <a class="stat-tab <?php echo ($phaseFilter === 'all') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl($userFilter, 'all'); ?>">Both</a>
        <a class="stat-tab <?php echo ($phaseFilter === 'reg') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl($userFilter, 'reg'); ?>">Regular Season</a>
        <a class="stat-tab <?php echo ($phaseFilter === 'po') ? 'active' : ''; ?>" href="<?php echo buildFilterUrl($userFilter, 'po'); ?>">Playoffs</a>
    </div>
</div>

<?php foreach ($sections as $sec): ?>
    <div class="flex-row" style="margin-top: 22px; margin-bottom: 6px; justify-content: space-between; max-width: 1100px;">
        <h2 style="margin:0;"><?php echo $sec['title']; ?></h2>
        <div style="font-size: 0.9rem;">
            <a class="leader" href="<?php echo $sec['gameLink']; ?>">Full Game Records →</a>
            &nbsp;|&nbsp;
            <a class="leader" href="<?php echo $sec['seasonLink']; ?>">Full Season/Career Leaders →</a>
        </div>
    </div>

    <table style="width: 100%; max-width: 1100px; margin-bottom: 16px;">
        <thead>
            <tr>
                <th style="width: 22%;">Stat Category</th>
                <th style="width: 26%;">Single-Game Record</th>
                <th style="width: 26%;">Single-Season Record</th>
                <th style="width: 26%;">Career Record</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sec['stats'] as $st): ?>
                <tr>
                    <td><strong><?php echo $st['label']; ?></strong></td>
                    <td><?php echo getTopRecord($conn, $sec['table'], $st['col'], $sec['playerPage'], 'game',   $whereSql, $params, $st['dec']); ?></td>
                    <td><?php echo getTopRecord($conn, $sec['table'], $st['col'], $sec['playerPage'], 'season', $whereSql, $params, $st['dec']); ?></td>
                    <td><?php echo getTopRecord($conn, $sec['table'], $st['col'], $sec['playerPage'], 'career', $whereSql, $params, $st['dec']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endforeach; ?>

<?php $conn = null; ?>
</body>
</html>
