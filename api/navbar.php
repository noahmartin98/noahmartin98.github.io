<?php $season = $season ?? null; ?>

<nav class="navbar">
    <ul class="nav-links">
        <li><a href="../home.html">Home</a></li>
        <li><a href="/api/leadersPass.php">Passing</a></li>
        <li><a href="/api/leadersRush.php">Rushing</a></li>
        <li><a href="/api/leadersRec.php">Receiving</a></li>
        <li><a href="/api/leadersDef.php">Defense</a></li>
        <li>
            <a href="/api/scoreboard.php<?= $season ? '?season=' . urlencode($season) : '' ?>">
                Scores
            </a>
        </li>

        <li class="dropdown">
            <a href="#">Teams ▾</a>
            <div class="dropdown-menu teams-grid">
                <?php
                if (isset($conn)) {
                    $navTeams = $conn->query("SELECT * FROM team ORDER BY Abbr ASC");
                    while ($t = $navTeams->fetch(PDO::FETCH_ASSOC)) {
                        $tId = $t['Team_ID'] ?? $t['team_id'];
                        $tLabel = $t['Team_Name'] ?? $t['Abbr'];
                        echo "<a href='/api/teamPage.php?teamid=" . urlencode($tId) . "'>" . htmlspecialchars($tLabel) . "</a>";
                    }
                }
                ?>
            </div>
        </li>

        <li class="dropdown">
            <a href="#">League ▾</a>
            <div class="dropdown-menu">
                <a href="/api/seasonOverview.php">Season Overview</a>
                <a href="/api/standings.php">Standings</a>
                <a href="/api/teamSeasons.php">Team Seasons</a>
                <a href="/api/bracket.php">Playoff Brackets</a>
                <a href="/api/players.php">Players</a>
                <a href="/api/scorigami.php">Scorigami</a>
                <hr style="border:0; border-top:1px solid #c8e6c9; margin:4px 0;">
                <a href="/api/matchup.php">Team Matchup</a>
                <a href="/api/userVsCpu.php">shady vs. CPU</a>
            </div>
        </li>

        <li class="dropdown">
            <a href="#">Records ▾</a>
            <div class="dropdown-menu right-align">
                <a href="/api/records.php">Player Record Book</a>
                <a href="/api/teamRecords.php">Team Record Book</a>
                <hr style="border:0; border-top:1px solid #c8e6c9; margin:4px 0;">
                <a href="/api/allRecordsPass.php">Game Stats: Passing</a>
                <a href="/api/allRecordsRush.php">Game Stats: Rushing</a>
                <a href="/api/allRecordsRec.php">Game Stats: Receiving</a>
                <a href="/api/allRecordsDef.php">Game Stats: Defense</a>
                <a href="/api/allRecordsTeam.php">Game Stats: Team</a>
                <a href="/api/allRecordsGames.php">Game Stats: Combined</a>
            </div>
        </li>

        <li><a href="/api/importStats.php">Import Stats</a></li>
    </ul>
</nav>
