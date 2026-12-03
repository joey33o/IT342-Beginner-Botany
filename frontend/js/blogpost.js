let availablePosts = [];

const searchInput = document.getElementById('searchBarCustom');
const searchButton = document.getElementById('searchBtnCustom');
const resultsDropdown = document.getElementById('searchResultsCustom');

// 1. Load all blog posts on page load for instant autocomplete
document.addEventListener('DOMContentLoaded', async () => {
    try {
        const response = await fetch('/api/get-items');
        if (!response.ok) throw new Error(`Status: ${response.status}`);
        availablePosts = await response.json();
    } catch (error) {
        console.error('Failed to load posts:', error);
    }
});

// 2. Filter stored posts as the user types
searchInput.addEventListener('input', (event) => {
    const query = event.target.value.trim().toLowerCase();

    if (!query) {
        resultsDropdown.innerHTML = '';
        return;
    }

    const matches = availablePosts.filter(post =>
        (post.header || '').toLowerCase().includes(query)
    );

    renderDropdown(matches);
});

// 3. Navigate on Enter key OR Search button click
searchInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        goToBlogPost(searchInput.value.trim());
    }
});

searchButton.addEventListener('click', () => {
    goToBlogPost(searchInput.value.trim());
});

// 4. Navigate when clicking a dropdown suggestion
resultsDropdown.addEventListener('click', (event) => {
    const item = event.target.closest('.dropdown-item');
    if (!item) return;

    goToBlogPost(item.textContent.trim());
});

// Close dropdown if clicking outside
document.addEventListener('click', (event) => {
    if (!event.target.closest('.search-wrapper')) {
        resultsDropdown.innerHTML = '';
    }
});

function goToBlogPost(query) {
    if (!query) return;
    // Adjust path if blogpost.html is in /html/blogpost.html vs current folder
    window.location.href = `blogpost.html?q=${encodeURIComponent(query)}`;
}

function renderDropdown(matches) {
    if (matches.length === 0) {
        resultsDropdown.innerHTML = '<div class="no-match">No matching posts found</div>';
        return;
    }

    resultsDropdown.innerHTML = matches
        .slice(0, 8)
        .map(post => `<div class="dropdown-item">${escapeHTML(post.header)}</div>`)
        .join('');
}

function escapeHTML(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}