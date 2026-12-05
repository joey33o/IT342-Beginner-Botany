<?php

/*
    weatherAPI.php
    Gets two things for the map page from one ZIP code:
        - a link for the Google Map (it uses our Google key from keys.php)
        - a weekly weather forecast (from the free National Weather Service)
*/

header("Content-Type: application/json");
require_once "/var/www/private/logging.php";

//Make a reference to the Keys file protected inside the directory
require_once "/var/www/private/keys.php";

//1) Only accept POST requests (same as plantAPI.php)
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {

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
            zip: x
        }
    */
        $request = json_decode(file_get_contents("php://input"), true);

        if (!is_array($request)) {

            sendResponse(400, [
                "status" => "error",
                "message" => "Invalid request data."
            ]);

        }

//3) Validate the ZIP code (5 numbers)
        $zip = $request["zip"] ?? "";

        if (!preg_match("/^[0-9]{5}$/", $zip)) {

            sendResponse(400, [
                "status" => "error",
                "message" => "Enter a valid 5-digit ZIP code."
            ]);

        }

//4) Build the Google Map link
        // The map doesn't need any outside request, so we make the link first.
        // That way the map still shows even if the weather service is down.
        $mapUrl = "";

        if (isset($GOOGLE_MAPS_KEY) && $GOOGLE_MAPS_KEY !== "") {

            $mapUrl = "https://www.google.com/maps/embed/v1/place?"
                . http_build_query([
                    "key" => $GOOGLE_MAPS_KEY,
                    "q" => $zip . ", USA"
                ]);

        } else {

            error_log("Google Maps key is missing.");

        }

//5) Get the weather and send everything back
        try {

            //5.1 Turn the ZIP code into a location (latitude and longitude)
            $location = getLocation($zip);

            //5.2 Get the weekly forecast for that location
            $days = getForecast($location["lat"], $location["lon"]);

            sendResponse(200, [
                "status" => "success",
                "zip" => $zip,
                "mapUrl" => $mapUrl,
                "days" => $days
            ]);

        } catch (Exception $error) {

            error_log("Weather API Error: " . $error->getMessage());

            // Still send the map link, so the map can show without the weather.
            sendResponse(502, [
                "status" => "error",
                "message" => "Unable to get the forecast right now. Please try again.",
                "mapUrl" => $mapUrl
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

//Make a request to another website and return its JSON answer
function weatherRequest($url) {

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        // The weather service requires every request to say who is asking.
        CURLOPT_USERAGENT => "BeginnerBotany/1.0 (NJIT IT 342 student project)"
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

//Get the latitude and longitude of a ZIP code
//(the same website plantAPI.php uses for the growing zone also gives us the location)
function getLocation($zip) {

    $data = weatherRequest("https://phzmapi.org/" . $zip . ".json");

    if (!isset($data["coordinates"]["lat"]) || !isset($data["coordinates"]["lon"])) {

        throw new Exception("Location not found for ZIP " . $zip);

    }

    // The weather service only accepts up to 4 numbers after the decimal point.
    return [
        "lat" => round((float)$data["coordinates"]["lat"], 4),
        "lon" => round((float)$data["coordinates"]["lon"], 4)
    ];

}

//Get the weekly forecast for a location, one entry per day
function getForecast($lat, $lon) {

    // Step 1: ask the weather service which forecast covers this location.
    $point = weatherRequest("https://api.weather.gov/points/" . $lat . "," . $lon);

    if (!isset($point["properties"]["forecast"])) {

        throw new Exception("No forecast link for this location.");

    }

    // Step 2: get that forecast.
    $forecast = weatherRequest($point["properties"]["forecast"]);

    if (!isset($forecast["properties"]["periods"]) || !is_array($forecast["properties"]["periods"])) {

        throw new Exception("Invalid forecast data.");

    }

    // The forecast comes in half days (Today, Tonight, Tuesday, Tuesday Night...).
    // We only keep the daytime ones, so we get one box per day.
    $days = [];

    foreach ($forecast["properties"]["periods"] as $period) {

        if ($period["isDaytime"]) {

            $days[] = [
                "name" => $period["name"],
                "temperature" => $period["temperature"],
                "forecast" => $period["shortForecast"]
            ];

        }

    }

    return $days;

}

?>
