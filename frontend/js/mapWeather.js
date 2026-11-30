// ===== MAP + WEEKLY WEATHER =====
// When someone searches a ZIP code, this asks our PHP backend (weatherAPI.php)
// for the Google Map link and the weekly forecast.
// It runs at the same time as the plant search in newPlants.js.


// Grab page elements
const mapFrame = document.getElementById("mapFrame");
const mapMessage = document.getElementById("mapMessage");
const weatherList = document.getElementById("weatherList");
const weatherSource = document.getElementById("weatherSource");


// ===== ZIP SEARCH =====

document.getElementById("zoneSearch").addEventListener("submit", function (event) {

    event.preventDefault();

    const zip = document.getElementById("zip").value.trim();

    // newPlants.js already shows a message for a wrong ZIP, so we just stop.
    if (!/^\d{5}$/.test(zip)) {
        return;
    }

    loadMapAndWeather(zip);

});


// Asks the backend for the map link and forecast, then shows them
async function loadMapAndWeather(zip) {

    mapMessage.textContent = "Loading the map...";
    showWeatherMessage("Loading the forecast...");

    try {

        // Send ZIP to backend
        const response = await fetch("/weatherAPI", {

            method: "POST",

            headers: {
                "Content-Type": "application/json"
            },

            body: JSON.stringify({
                zip: zip
            })

        });

        const data = await response.json();

        // Show the map (the link comes back even if the weather fails)
        if (data.mapUrl) {

            mapFrame.src = data.mapUrl;
            mapFrame.hidden = false;
            mapMessage.hidden = true;

        } else {

            mapFrame.hidden = true;
            mapMessage.hidden = false;
            mapMessage.textContent = "The map isn't available right now.";

        }

        // Handle weather errors
        if (!response.ok || data.status !== "success") {

            showWeatherMessage(data.message || "Unable to get the forecast right now.");

            return;

        }

        drawForecast(data.days);

        weatherSource.textContent = "Forecast from the National Weather Service.";

    } catch (error) {

        console.error("Weather API Error:", error);

        mapMessage.textContent = "The map isn't available right now.";

        showWeatherMessage("Something went wrong. Please try again.");

    }

}


// ===== WEEKLY FORECAST =====

// Shows one message in the forecast area (loading or an error)
function showWeatherMessage(text) {

    weatherList.innerHTML = "";

    const item = document.createElement("li");
    item.className = "text-muted";
    item.textContent = text;

    weatherList.appendChild(item);

    weatherSource.textContent = "";

}


// Makes one box per day: day name, a weather picture, the temperature, and a short forecast
function drawForecast(days) {

    weatherList.innerHTML = "";

    if (!days || days.length === 0) {

        showWeatherMessage("No forecast found for this ZIP code.");

        return;

    }

    for (let i = 0; i < days.length; i++) {

        const day = days[i];

        const item = document.createElement("li");
        item.className = "weather-day";

        const name = document.createElement("strong");
        name.textContent = day.name;

        const picture = document.createElement("span");
        picture.className = "weather-icon";
        picture.textContent = weatherEmoji(day.forecast);

        const temp = document.createElement("span");
        temp.className = "weather-temps";
        temp.textContent = day.temperature + "°F";

        const words = document.createElement("span");
        words.className = "weather-words";
        words.textContent = day.forecast;

        item.append(name, picture, temp, words);

        weatherList.appendChild(item);

    }

}


// Picks a picture from the forecast words (for example "Chance Rain Showers" → 🌧️)
function weatherEmoji(forecast) {

    const text = forecast.toLowerCase();

    if (text.includes("thunder")) {
        return "⛈️";
    }

    if (text.includes("snow")) {
        return "❄️";
    }

    if (text.includes("rain") || text.includes("shower")) {
        return "🌧️";
    }

    if (text.includes("cloud")) {
        return "☁️";
    }

    if (text.includes("sun") || text.includes("clear")) {
        return "☀️";
    }

    return "🌤️";

}
