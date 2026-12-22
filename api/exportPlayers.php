<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>Export Season Players</title>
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

require 'navbar.php';

function getCategoryList($conn, $table, $orderSql, $season) {
    $sql = "SELECT 
                p.Player_Name AS Player,
                GROUP_CONCAT(DISTINCT pos.Pos_Abbr SEPARATOR ', ') AS Pos,
                GROUP_CONCAT(DISTINCT tm.Abbr SEPARATOR ', ') AS Team
            FROM $table s
            INNER JOIN player p ON s.Player_ID = p.Player_ID
            INNER JOIN pos pos  ON s.Pos_ID    = pos.Pos_ID
            INNER JOIN team tm  ON s.Team_ID   = tm.Team_ID
            INNER JOIN game g   ON s.Game_ID   = g.game_id
            WHERE g.season = :season
            GROUP BY p.Player_ID, p.Player_Name
            ORDER BY $orderSql, p.Player_Name ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute([':season' => $season]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$passList = getCategoryList($conn, 'pass_statline', 'SUM(s.Yds) DESC, SUM(s.TD) DESC', $season);
$rushList = getCategoryList($conn, 'rush_statline', 'SUM(s.Yds) DESC, SUM(s.TD) DESC', $season);
$recList  = getCategoryList($conn, 'rec_statline',  'SUM(s.Yds) DESC, SUM(s.Rec) DESC', $season);
$defList  = getCategoryList($conn, 'def_statline',  'SUM(s.Sack) DESC, SUM(s.INTR) DESC, SUM(s.FF) DESC, SUM(s.FR) DESC, SUM(s.TD) DESC, SUM(s.TFL) DESC, SUM(s.PDEF) DESC', $season);

$maxRows = max(count($passList), count($rushList), count($recList), count($defList));
?>

<div class="flex-row" id="table-header-bar" style="gap: 16px; align-items: center;">
    <h1><?php echo htmlspecialchars($season); ?> Season Player Export</h1>
    <?php seasonDropdownForm($allSeasons, $season, null, null, false, false); ?>
    <button type="button" onclick="copyTableForSheets()">Copy All 4 Columns for Sheets</button>
    <span id="copy-status" style="color:#1b5e20; font-weight:bold;"></span>
</div>

<p style="color:#555; font-size:0.9rem;">
    Click <strong>Copy All 4 Columns for Sheets</strong>, then click cell <strong>A3</strong> in your Google Sheet and press <strong>Ctrl + V</strong>.
</p>

<?php
echo '<table id="export-table" style="width:100%; max-width:1200px; margin-bottom:24px;">';
echo '<thead>';
echo '<tr><th colspan="3" style="text-align:center;">Passing</th><th colspan="3" style="text-align:center;">Rushing</th><th colspan="3" style="text-align:center;">Receiving</th><th colspan="3" style="text-align:center;">Defensive</th></tr>';
echo '<tr><th>Player</th><th>Pos</th><th>Team</th><th>Player</th><th>Pos</th><th>Team</th><th>Player</th><th>Pos</th><th>Team</th><th>Player</th><th>Pos</th><th>Team</th></tr>';
echo '</thead><tbody>';

for ($i = 0; $i < $maxRows; $i++) {
    echo '<tr>';
    foreach ([$passList, $rushList, $recList, $defList] as $list) {
        if (isset($list[$i])) {
            echo '<td>' . htmlspecialchars($list[$i]['Player']) . '</td>';
            echo '<td>' . htmlspecialchars($list[$i]['Pos']) . '</td>';
            echo '<td>' . htmlspecialchars($list[$i]['Team']) . '</td>';
        } else {
            echo '<td></td><td></td><td></td>';
        }
    }
    echo '</tr>';
}

echo '</tbody></table>';
$conn = null;
?>

<script>
function copyTableForSheets() {
    const tbody = document.querySelector('#export-table tbody');
    let lines = [];
    for (const row of tbody.rows) {
        let cells = [];
        for (const cell of row.cells) {
            cells.push(cell.innerText.trim());
        }
        lines.push(cells.join('\t'));
    }
    navigator.clipboard.writeText(lines.join('\n')).then(() => {
        document.getElementById('copy-status').innerText = 'Copied ' + tbody.rows.length + ' rows!';
        setTimeout(() => { document.getElementById('copy-status').innerText = ''; }, 3000);
    });
}
</script>

</body>
</html>
