let availablePlants = [];

const searchInput = document.getElementById('searchBarCustom');
const searchButton = document.getElementById('searchBtnCustom');
const resultsDropdown = document.getElementById('searchResultsCustom');
const detailContainer = document.getElementById('plantDetailContainer');

// 1. Load all plants on page load
document.addEventListener('DOMContentLoaded', async () => {
    try {
        const response = await fetch('/api/get_items.php');
        if (!response.ok) throw new Error(`Status: ${response.status}`);
        availablePlants = await response.json();
    } catch (error) {
        console.error('Failed to load plants:', error);
    }
});

// 2. Filter stored plants as the user types
searchInput.addEventListener('input', (event) => {
    const query = event.target.value.trim().toLowerCase();

    if (!query) {
        resultsDropdown.innerHTML = '';
        return;
    }

    const matches = availablePlants.filter(plant =>
        plant.name.toLowerCase().includes(query)
    );

    renderDropdown(matches);
});

// 3. Trigger search on Enter key OR Search button click
searchInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        triggerSearch();
    }
});

searchButton.addEventListener('click', () => {
    triggerSearch();
});

// 4. Allow clicking a dropdown item directly
resultsDropdown.addEventListener('click', (event) => {
    const item = event.target.closest('.dropdown-item');
    if (!item) return;

    searchInput.value = item.textContent;
    resultsDropdown.innerHTML = '';
    fetchPlantDetails(item.textContent);
});

// Close dropdown if user clicks outside the search area
document.addEventListener('click', (event) => {
    if (!event.target.closest('.search-wrapper')) {
        resultsDropdown.innerHTML = '';
    }
});

function triggerSearch() {
    const query = searchInput.value.trim();
    if (!query) return;
    resultsDropdown.innerHTML = '';
    fetchPlantDetails(query);
}

async function fetchPlantDetails(query) {
    try {
        const response = await fetch(`/api/get_item_details.php?q=${encodeURIComponent(query)}`);

        if (response.status === 404) {
            window.location.href = '/404.html';
            return;
        }

        if (!response.ok) throw new Error(`Status: ${response.status}`);

        const plant = await response.json();
        populatePage(plant);

    } catch (error) {
        console.error('Error fetching plant details:', error);
    }
}

function renderDropdown(matches) {
    if (matches.length === 0) {
        resultsDropdown.innerHTML = '<div class="no-match">No matching plants found</div>';
        return;
    }

    resultsDropdown.innerHTML = matches
        .slice(0, 8)
        .map(plant => `<div class="dropdown-item">${escapeHTML(plant.name)}</div>`)
        .join('');
}

function populatePage(plant) {
    detailContainer.style.display = 'block';
    detailContainer.innerHTML = `
        <h3>${escapeHTML(plant.name)}</h3>
        <p>${escapeHTML(plant.description)}</p>
    `;
}

function escapeHTML(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}