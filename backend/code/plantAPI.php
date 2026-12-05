
<?php

header("Content-Type: application/json");

//Make a reference to the Keys file protected inside the directory
require_once "/var/www/private/keys.php";
require_once "/var/www/private/logging.php";

//1) Determine the type of HTTP request being sent
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                log_event('INVALID_HTTP', 'User attempted to use wrong request');

            header("Allow: POST");

            sendResponse(405, [
                "status" => "error",
                "message" => "POST requests only."
            ]);

        }

//2) Retrieve JSON from frontend.
    /*
        EXPECTED INPUT 
        {
            zip:x
        }
            OR
        {
            zip:x
            action:y
            plantId: z
        }
            action is to determing if the client is requesting for specific plant details and will make another type of API request to the main API
    */
        $request = json_decode(file_get_contents("php://input"), true);


//3) Validate Data from client and from server
        //validate client data
        if (!is_array($request)) {

            sendResponse(400, [
                "status" => "error",
                "message" => "Invalid request data."
            ]);

        }
        // Validate API key.
        if (!isset($PERENUAL_KEY) || $PERENUAL_KEY === "") {

            error_log("Perenual API key is missing.");

            sendResponse(500, [
                "status" => "error",
                "message" => "Plant service is currently unavailable."
            ]);

        }


//4) Determine requested action.
        //If no action is provided, default to ZIP search.
        $action = $request["action"] ?? "search";

//4A) get details of the plants from the API
        if ($action === "details") {

//4A.1 Get and validate the Data 
            $plantId = filter_var(
                $request["plantId"] ?? null,
                FILTER_VALIDATE_INT
            );

            // Validate plant ID.
            if ($plantId === false || $plantId === null || $plantId <= 0) {

                sendResponse(400, [
                    "status" => "error",
                    "message" => "Invalid plant ID."
                ]);

            }

//4A.2 Make request with valid data and send back appropriate data
            try {

                // Retrieve details for the selected plant.
                $plant = getPlantDetails($plantId, $PERENUAL_KEY);

                // Return plant details to JavaScript.
                sendResponse(200, [

                    "status" => "success",
                    "plant" => $plant

                ]);

            } catch (Exception $error) {

                error_log("Plant Details Error: " . $error->getMessage());

                sendResponse(502, [
                    "status" => "error",
                    "message" => "Unable to retrieve plant details."
                ]);

            }

        }

//4B) get details of the plants from the API
        elseif ($action === "search") {

//4B.1 get and validate the data 
            // Retrieve ZIP code.
            $zip = $request["zip"] ?? "";

            // Validate ZIP code.
            if (!preg_match("/^[0-9]{5}$/", $zip)) {

                sendResponse(400, [
                    "status" => "error",
                    "message" => "Enter a valid 5-digit ZIP code."
                ]);

            }

            try {
//4B.2 Retrieve growing zone using ZIP code.
                $zone = getGrowingZone($zip);

                // Convert zone "7b" into integer 7.
                $zoneNumber = (int)$zone;

//4B.3 Retrieve plants using the growing zone. AND return proper data
                $plants = getPlants($zoneNumber, $PERENUAL_KEY);

                // Return final response to JavaScript.
                sendResponse(200, [

                    "status" => "success",
                    "zip" => $zip,
                    "zone" => $zone,
                    "plants" => $plants

                ]);

            } catch (Exception $error) {

                error_log("Plant API Error: " . $error->getMessage());

                sendResponse(502, [
                    "status" => "error",
                    "message" => "Unable to retrieve plant information. Please try again."
                ]);

            }

        }

        else {

            sendResponse(400, [
                "status" => "error",
                "message" => "Invalid API action."
            ]);

        }

/*
================== Functions used for this script ===================================================================================================
*/

//Build out response for the front end 
function sendResponse($statusCode, $data) {

    http_response_code($statusCode);

    echo json_encode($data, JSON_UNESCAPED_SLASHES);

    exit;
}

//Make the request specified using skeleton function
function apiRequest($url) {

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($curl);

    if ($response === false) {

        $error = curl_error($curl);

        curl_close($curl);

        throw new Exception("External API connection failed: " . $error);

    }

    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($httpCode < 200 || $httpCode >= 300) {

        throw new Exception("External API returned HTTP " . $httpCode);

    }

    $data = json_decode($response, true);

    if (!is_array($data)) {

        throw new Exception("Invalid JSON received from external API.");

    }

    return $data;

}


//Create data needed to feed into api request and make the first api request with zipcode
function getGrowingZone($zip) {

    $url = "https://phzmapi.org/" . $zip . ".json";

    $data = apiRequest($url);

    if (!isset($data["zone"])) {

        throw new Exception("Growing zone not found.");

    }

    return $data["zone"];

}

//Get the plants needed and structure the response to expected fron end input
function getPlants($zoneNumber, $apiKey) {

    // Difficulty classifications
    $levels = [

        [
            "name" => "Easy",
            "watering" => "minimum",
            "className" => "level-easy"
        ],

        [
            "name" => "Moderate",
            "watering" => "average",
            "className" => "level-moderate"
        ],

        [
            "name" => "Hard",
            "watering" => "frequent",
            "className" => "level-hard"
        ]

    ];

    $plants = [];

    // Make one Perenual request per difficulty level.
    foreach ($levels as $level) {

        $parameters = [

            "key" => $apiKey,
            "hardiness" => $zoneNumber,
            "edible" => 1,
            "watering" => $level["watering"]

        ];

        $url = "https://perenual.com/api/v2/species-list?"
            . http_build_query($parameters);

        $data = apiRequest($url);

        if (!isset($data["data"]) || !is_array($data["data"])) {

            throw new Exception("Invalid plant data received from Perenual.");

        }

        // Process each returned plant.
        foreach ($data["data"] as $plant) {

            // Ignore malformed entries.
            if (!is_array($plant) || !isset($plant["id"])) {
                continue;
            }

            // Ignore API upgrade messages.
            if (
                !isset($plant["common_name"]) ||
                strpos((string)$plant["common_name"], "Upgrade") !== false
            ) {
                continue;
            }

            // Ensure JavaScript receives the expected data types.
            $plant["common_name"] = (string)$plant["common_name"];

            $plant["scientific_name"] =
                isset($plant["scientific_name"]) &&
                is_array($plant["scientific_name"])
                    ? $plant["scientific_name"]
                    : [];

            $plant["default_image"] =
                isset($plant["default_image"]) &&
                is_array($plant["default_image"])
                    ? $plant["default_image"]
                    : null;

            // Assign difficulty information.
            $plant["level"] = [

                "name" => $level["name"],
                "className" => $level["className"]

            ];

            $plants[] = $plant;

        }

    }

    return $plants;

}

//get specific plant details from same plant API
function getPlantDetails($plantId, $apiKey) {

    $parameters = [
        "key" => $apiKey
    ];

    $url = "https://perenual.com/api/v2/species/details/"
        . $plantId . "?"
        . http_build_query($parameters);

    $data = apiRequest($url);

    if (!isset($data["id"])) {

        throw new Exception("Plant details not found.");

    }

    return $data;

}

?>
