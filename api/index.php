<?php
// Get the requested URL path (e.g., /api/users or /api/login)
$requestUri = $_SERVER['REQUEST_URI'];

// Strip out query strings (e.g., ?id=123)
$path = parse_url($requestUri, PHP_URL_PATH);

// Clean up the path: strip trailing slashes so /api/users/ matches /api/users
$path = rtrim($path, '/');

// Route the request to the correct file based on the URL path
// ROUTER: Match both Vercel's internal rewritten paths and direct paths
switch ($path) {
    case '/api/bracket.php':
    case '/bracket':
        include __DIR__ . '/bracket.php';
        break;

    case '/api/databaseConnect.php':
    case '/databaseConnect':
        include __DIR__ . '/databaseConnect.php';
        break;

    case '/api/leadersDef.php':
    case '/leadersDef':
        include __DIR__ . '/leadersDef.php';
        break;

    case '/api/gamePage.php':
    case '/gamePage':
        include __DIR__ . '/gamePage.php';
        break;

    case '/api/navbar.php':
    case '/navbar':
        include __DIR__ . '/navbar.php';
        break;

    case '/api/leadersPass.php':
    case '/leadersPass':
        include __DIR__ . '/leadersPass.php';
        break;

    case '/api/playerPageDef.php':
    case '/playerPageDef':
        include __DIR__ . '/playerPageDef.php';
        break;
    
    case '/api/playerPagePass.php':
    case '/playerPagePass':
        include __DIR__ . '/playerPagePass.php';
        break;

    case '/api/playerPageRec.php':
    case '/playerPageRec':
        include __DIR__ . '/playerPageRec.php';
        break;

    case '/api/playerPageRush.php':
    case '/playerPageRush':
        include __DIR__ . '/playerPageRush.php';
        break;

    case '/api/leadersRec.php':
    case '/leadersRec':
        include __DIR__ . '/leadersRec.php';
        break;

    case '/api/leadersRush.php':
    case '/leadersRush':
        include __DIR__ . '/leadersRush.php';
        break;

    case '/api/scoreboard.php':
    case '/scoreboard':
        include __DIR__ . '/scoreboard.php';
        break;

    case '/api/teamPage.php':
    case '/teamPage':
        include __DIR__ . '/teamPage.php';
        break;

    case '/api/passingGames.php':
    case '/passingGames':
        include __DIR__ . '/passingGames.php';
        break;

    case '/api/allRecordsPass.php':
    case '/allRecordsPass':
        include __DIR__ . '/allRecordsPass.php';
        break;

    case '/api/allRecordsRush.php':
    case '/allRecordsRush':
        include __DIR__ . '/allRecordsRush.php';
        break;

    case '/api/allRecordsRec.php':
    case '/allRecordsRec':
        include __DIR__ . '/allRecordsRec.php';
        break;
    
    case '/api/allRecordsDef.php':
    case '/allRecordsDef':
        include __DIR__ . '/allRecordsDef.php';
        break;

    case '/api/importStats.php':
    case '/importStats':
        include __DIR__ . '/importStats.php';
        break;

    case '/api/teamSummary.php':
    case '/teamSummary':
        include __DIR__ . '/teamSummary.php';
        break;

    case '/api/sqlRunner.php':
    case '/sqlRunner':
        include __DIR__ . '/sqlRunner.php';
        break;

    case '/api/standings.php':
    case '/standings':
        include __DIR__ . '/standings.php';
        break;

    case '/api/records.php':
    case '/records':
        include __DIR__ . '/records.php';
        break;

    case '/api/seasonOverview.php':
    case '/seasonOverview':
        include __DIR__ . '/seasonOverview.php';
        break;

    case '/api/allRecordsTeam.php':
    case '/allRecordsTeam':
        include __DIR__ . '/allRecordsTeam.php';
        break;

    case '/api/allRecordsGames.php':
    case '/allRecordsGames':
        include __DIR__ . '/allRecordsGames.php';
        break;

    case '/api/teamRecords.php':
    case '/teamRecords':
        include __DIR__ . '/teamRecords.php';
        break;

    case '/api/scorigami.php':
    case '/scorigami':
        include __DIR__ . '/scorigami.php';
        break;

    case '/api/players.php':
    case '/players':
        include __DIR__ . '/players.php';
        break;

    case '/api/teamSeasons.php':
    case '/teamSeasons':
        include __DIR__ . '/teamSeasons.php';
        break;

    case '/api/matchup.php':
    case '/matchup':
        include __DIR__ . '/matchup.php';
        break;

    case '/api/exportPlayers.php':
    case '/exportPlayers':
        include __DIR__ . '/exportPlayers.php';
        break;

    case '/api/userVsCpu.php':
    case '/userVsCpu':
        include __DIR__ . '/userVsCpu.php';
        break;

    case '/api/teamReport.php':
    case '/teamReport':
        include __DIR__ . '/teamReport.php';
        break;

    
    // Add a case block for each of your other PHP files here...

    default:
        // Debug mode: If it still fails, this tells us exactly what path PHP is seeing!
        http_response_code(404);
        echo json_encode([
            "error" => "Endpoint not found",
            "debug_received_path" => $path
        ]);
        break;
}
