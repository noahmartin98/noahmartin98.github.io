<?php
function seasonDropdownForm($seasons, $selectedSeason, $paramName = null, $paramValue = null, $isSmall = true, $includeTotal = true, $includePlayoffs = false) {
    $sizeClass = $isSmall ? 'small' : '';
    ?>
    <form method="get">
        <?php if (!empty($paramName) && $paramValue !== null): ?>
            <input type="hidden" name="<?php echo htmlspecialchars($paramName); ?>" value="<?php echo htmlspecialchars($paramValue); ?>">
        <?php endif; ?>
        <select class="season-select <?php echo $sizeClass; ?>" name="season" onchange="this.form.submit()">
            <?php if ($includeTotal): ?>
                <option value="Total" <?php if ($selectedSeason === 'Total') echo 'selected'; ?>>All Seasons</option>
            <?php endif; ?>
            <?php if ($includePlayoffs): ?>
                <option value="Playoffs" <?php if ($selectedSeason === 'Playoffs') echo 'selected'; ?>>Playoffs</option>
            <?php endif; ?>
            <?php foreach ($seasons as $yr): ?>
                <option value="<?php echo $yr; ?>" <?php if ($selectedSeason == $yr) echo 'selected'; ?>>
                    <?php echo $yr; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php
}

function getSeasons($conn, $table = 'game') {
    // Whitelist allowed tables so the query is 100% SQL-injection safe
    $allowed = ['game', 'pass_statline', 'rush_statline', 'rec_statline', 'def_statline'];
    if (!in_array($table, $allowed, true)) {
        $table = 'game';
    }

    if ($table === 'game') {
        $sql = "SELECT Season, MIN(Game_ID) AS first_game
                FROM game
                GROUP BY Season
                ORDER BY first_game ASC";
    } else {
        $sql = "SELECT game.Season, MIN(game.Game_ID) AS first_game
                FROM $table
                INNER JOIN game ON $table.Game_ID = game.Game_ID
                GROUP BY game.Season
                ORDER BY first_game ASC";
    }

    return $conn->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function getPlayerName($conn, $playerid) {
    if (!$playerid) {
        return "Player Not Found";
    }

    $sql = "SELECT Player_Name FROM player WHERE Player_ID = :playerid LIMIT 1;";
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':playerid', $playerid, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? $row["Player_Name"] : "Player Not Found";
}

function getTeamConference($abbr, $season) {
    $abbr = strtoupper($abbr);
    $season = (int)$season;

    // Handle historical conference realignments
    if ($abbr === 'SEA') {
        return ($season <= 2001) ? 'AFC' : 'NFC';
    }
    if ($abbr === 'TB' && $season === 1976) {
        return 'AFC';
    }

    // Standard AFC teams
    $afcTeams = [
        'BAL', 'BUF', 'CIN', 'CLE', 'DEN', 'HOU', 'IND', 'JAX',
        'KC', 'LAC', 'SD', 'LV', 'OAK', 'MIA', 'NE', 'NYJ', 'PIT', 'TEN'
    ];

    return in_array($abbr, $afcTeams) ? 'AFC' : 'NFC';
}

function getPlayerSeasonGames($conn, $playerid) {
    $sql = "SELECT g.Season, COUNT(DISTINCT ts.game_id) AS Gms
            FROM team_statline ts
            INNER JOIN game g ON ts.game_id = g.game_id
            WHERE (g.Season, ts.team_id) IN (
                SELECT g2.Season, s.Team_ID
                FROM (
                    SELECT Game_ID, Team_ID FROM pass_statline WHERE Player_ID = :p1
                    UNION
                    SELECT Game_ID, Team_ID FROM rush_statline WHERE Player_ID = :p2
                    UNION
                    SELECT Game_ID, Team_ID FROM rec_statline  WHERE Player_ID = :p3
                    UNION
                    SELECT Game_ID, Team_ID FROM def_statline  WHERE Player_ID = :p4
                ) s
                INNER JOIN game g2 ON s.Game_ID = g2.Game_ID
            )
            GROUP BY g.Season;";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':p1' => $playerid,
        ':p2' => $playerid,
        ':p3' => $playerid,
        ':p4' => $playerid
    ]);

    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // Returns [Season => Gms]
}

function getAllPlayersGames($conn, $season = 'Total', $phase = 'all') {
    $conditions = [];
    $params     = [];

    if ($season !== 'Total') {
        $conditions[]      = "g.Season = :season";
        $params[':season'] = $season;
    }

    if ($phase === 'reg') {
        $conditions[] = "g.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
    } elseif ($phase === 'po') {
        $conditions[] = "g.week IN ('WC', 'DIV', 'CC', 'SB')";
    }

    $whereSql = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

    $sql = "SELECT pt.Player_ID, COUNT(DISTINCT ts.game_id) AS gms
            FROM (
                SELECT DISTINCT s.Player_ID, s.Team_ID, g2.Season
                FROM (
                    SELECT Player_ID, Team_ID, Game_ID FROM pass_statline
                    UNION ALL
                    SELECT Player_ID, Team_ID, Game_ID FROM rush_statline
                    UNION ALL
                    SELECT Player_ID, Team_ID, Game_ID FROM rec_statline
                    UNION ALL
                    SELECT Player_ID, Team_ID, Game_ID FROM def_statline
                ) s
                INNER JOIN game g2 ON s.Game_ID = g2.game_id
            ) pt
            INNER JOIN team_statline ts ON pt.Team_ID = ts.team_id
            INNER JOIN game g ON ts.game_id = g.game_id AND g.Season = pt.Season
            $whereSql
            GROUP BY pt.Player_ID";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

function renderPlayerStatTabs($conn, $playerid, $activeTab, $season = 'Total') {
    $sql = "SELECT
                EXISTS(SELECT 1 FROM pass_statline WHERE Player_ID = :p1) AS has_pass,
                EXISTS(SELECT 1 FROM rush_statline WHERE Player_ID = :p2) AS has_rush,
                EXISTS(SELECT 1 FROM rec_statline  WHERE Player_ID = :p3) AS has_rec,
                EXISTS(SELECT 1 FROM def_statline  WHERE Player_ID = :p4) AS has_def";
    $stmt = $conn->prepare($sql);
    $stmt->execute([':p1' => $playerid, ':p2' => $playerid, ':p3' => $playerid, ':p4' => $playerid]);
    $flags = $stmt->fetch(PDO::FETCH_ASSOC);

    $tabs = [
        'pass' => ['label' => 'Passing',   'url' => '/api/playerPagePass.php', 'show' => !empty($flags['has_pass'])],
        'rush' => ['label' => 'Rushing',   'url' => '/api/playerPageRush.php', 'show' => !empty($flags['has_rush'])],
        'rec'  => ['label' => 'Receiving', 'url' => '/api/playerPageRec.php',  'show' => !empty($flags['has_rec'])],
        'def'  => ['label' => 'Defense',   'url' => '/api/playerPageDef.php',  'show' => !empty($flags['has_def'])],
    ];

    $seasonParam = ($season !== 'Total' && $season !== '') ? "&season=" . urlencode($season) : "";

    echo "<div class='stat-tabs'>";
    foreach ($tabs as $key => $tab) {
        if ($tab['show'] || $key === $activeTab) {
            $activeClass = ($key === $activeTab) ? 'active' : '';
            $href = $tab['url'] . "?playerid=" . urlencode($playerid) . $seasonParam;
            echo "<a class='stat-tab $activeClass' href='$href'>{$tab['label']}</a>";
        }
    }
    echo "</div>";
}

function renderLeadersHeader($conn, $title, $statTable, $season, $phase, $user = null) {
    $allSeasons = getSeasons($conn, $statTable);
    $pageName   = basename($_SERVER['PHP_SELF']);

    $userQuery = ($user !== null) ? "&user=" . urlencode($user) : "";

    $allUrl = "$pageName?season=" . urlencode($season) . "&phase=all{$userQuery}";
    $poUrl  = "$pageName?season=" . urlencode($season) . "&phase=po{$userQuery}";
    $regUrl = "$pageName?season=" . urlencode($season) . "&phase=reg{$userQuery}";
    ?>
    <div class="flex-row" id="table-header-bar" style="flex-wrap: wrap; gap: 16px; align-items: center;">
        <h1><?php echo htmlspecialchars($title); ?></h1>

        <form method="get">
            <input type="hidden" name="phase" value="<?php echo htmlspecialchars($phase); ?>">
            <?php if ($user !== null): ?>
                <input type="hidden" name="user" value="<?php echo htmlspecialchars($user); ?>">
            <?php endif; ?>
            <select class="season-select" name="season" onchange="this.form.submit()">
                <option value="Total" <?php if ($season === 'Total') echo 'selected'; ?>>All Seasons</option>
                <?php foreach ($allSeasons as $yr): ?>
                    <option value="<?php echo $yr; ?>" <?php if ($season == $yr) echo 'selected'; ?>>
                        <?php echo $yr; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <!-- Filter Group 1: Game Phase -->
        <div style="display:flex; align-items:center; gap:6px; border-left: 2px solid #c8e6c9; padding-left: 14px;">
            <a class="stat-tab <?php echo ($phase === 'all') ? 'active' : ''; ?>" href="<?php echo $allUrl; ?>">Both</a>
            <a class="stat-tab <?php echo ($phase === 'po') ? 'active' : ''; ?>" href="<?php echo $poUrl; ?>">Playoffs</a>
            <a class="stat-tab <?php echo ($phase === 'reg') ? 'active' : ''; ?>" href="<?php echo $regUrl; ?>">Regular Season</a>
        </div>

        <!-- Filter Group 2: User -->
        <?php if ($user !== null): ?>
            <?php
            $baseUserUrl = "$pageName?season=" . urlencode($season) . "&phase=" . urlencode($phase);
            ?>
            <div style="display:flex; align-items:center; gap:6px; border-left: 2px solid #c8e6c9; padding-left: 14px;">
                <a class="stat-tab <?php echo ($user === 'all') ? 'active' : ''; ?>" href="<?php echo $baseUserUrl; ?>&user=all">All Users</a>
                <a class="stat-tab <?php echo ($user === 'shady') ? 'active' : ''; ?>" href="<?php echo $baseUserUrl; ?>&user=shady">shady</a>
                <a class="stat-tab <?php echo ($user === 'CPU') ? 'active' : ''; ?>" href="<?php echo $baseUserUrl; ?>&user=CPU">CPU</a>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function buildLeadersFilter($season, $phase, $alias = 'game', $user = null, $tsAlias = 'ts') {
    $conditions = [];
    $params     = [];
    $groupBy    = "";

    if ($season !== "Total") {
        $conditions[]      = "$alias.Season = :season";
        $params[':season'] = $season;
        $groupBy           = ", $alias.Season";
    }

    if ($phase === 'reg') {
        $conditions[] = "$alias.week NOT IN ('WC', 'DIV', 'CC', 'SB')";
    } elseif ($phase === 'po') {
        $conditions[] = "$alias.week IN ('WC', 'DIV', 'CC', 'SB')";
    }

    if ($user === 'shady' || $user === 'CPU') {
        $conditions[]         = "$tsAlias.team_user = :team_user";
        $params[':team_user'] = $user;
    }

    $whereSql = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";
    return [$whereSql, $params, $groupBy];
}

/**
 * Fetches the #1 record (including all ties) for Single-Game, Single-Season, or Career.
 */
function getTopRecord($conn, $table, $col, $playerPage, $scope, $whereSql, $params, $isDecimal = false) {
    if ($scope === 'game') {
        $sql = "SELECT 
                    p.Player_ID, p.Player_Name, tm.Abbr AS team,
                    g.game_id, g.season, g.week,
                    s.$col AS val
                FROM $table s
                INNER JOIN player p ON s.Player_ID = p.Player_ID
                INNER JOIN team tm ON s.Team_ID = tm.Team_ID
                INNER JOIN game g ON s.Game_ID = g.Game_ID
                INNER JOIN team_statline ts ON s.Game_ID = ts.game_id AND s.Team_ID = ts.team_id
                $whereSql
                ORDER BY val DESC, g.game_id ASC
                LIMIT 25";
    } elseif ($scope === 'season') {
        $sql = "SELECT 
                    p.Player_ID, p.Player_Name,
                    GROUP_CONCAT(DISTINCT tm.Abbr SEPARATOR '/') AS team,
                    g.season,
                    SUM(s.$col) AS val
                FROM $table s
                INNER JOIN player p ON s.Player_ID = p.Player_ID
                INNER JOIN team tm ON s.Team_ID = tm.Team_ID
                INNER JOIN game g ON s.Game_ID = g.Game_ID
                INNER JOIN team_statline ts ON s.Game_ID = ts.game_id AND s.Team_ID = ts.team_id
                $whereSql
                GROUP BY p.Player_ID, p.Player_Name, g.season
                ORDER BY val DESC, g.season ASC
                LIMIT 25";
    } else { // 'career'
        $sql = "SELECT 
                    p.Player_ID, p.Player_Name,
                    GROUP_CONCAT(DISTINCT tm.Abbr SEPARATOR '/') AS team,
                    SUM(s.$col) AS val
                FROM $table s
                INNER JOIN player p ON s.Player_ID = p.Player_ID
                INNER JOIN team tm ON s.Team_ID = tm.Team_ID
                INNER JOIN game g ON s.Game_ID = g.Game_ID
                INNER JOIN team_statline ts ON s.Game_ID = ts.game_id AND s.Team_ID = ts.team_id
                $whereSql
                GROUP BY p.Player_ID, p.Player_Name
                ORDER BY val DESC, p.Player_ID ASC
                LIMIT 25";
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

?>
