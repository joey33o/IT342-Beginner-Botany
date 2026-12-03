let availablePosts = [];

const searchInput = document.getElementById('searchBarCustom');
const searchButton = document.getElementById('searchBtnCustom');
const resultsDropdown = document.getElementById('searchResultsCustom');

// 1. Load all blog posts (id, header, description) on page load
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

// 3. Handle Enter key or Search button click
searchInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        handleSearchSubmit();
    }
});

searchButton.addEventListener('click', () => {
    handleSearchSubmit();
});

// 4. Handle clicking a dropdown item directly using its stored ID
resultsDropdown.addEventListener('click', (event) => {
    const item = event.target.closest('.dropdown-item');
    if (!item) return;

    const postId = item.dataset.id;
    if (postId) {
        window.location.href = `blogpost.html?id=${encodeURIComponent(postId)}`;
    }
});

// Close dropdown if clicking outside
document.addEventListener('click', (event) => {
    if (!event.target.closest('.search-wrapper')) {
        resultsDropdown.innerHTML = '';
    }
});

function handleSearchSubmit() {
    const rawQuery = searchInput.value.trim();
    if (!rawQuery) return;

    const query = rawQuery.toLowerCase();

    // Look for an exact header match first, or fall back to a partial match
    const match =
        availablePosts.find(post => (post.header || '').toLowerCase() === query) ||
        availablePosts.find(post => (post.header || '').toLowerCase().includes(query));

    if (match && match.id) {
        window.location.href = `blogpost.html?id=${encodeURIComponent(match.id)}`;
    } else {
        window.location.href = '/404.html';
    }
}

function renderDropdown(matches) {
    if (matches.length === 0) {
        resultsDropdown.innerHTML = '<div class="no-match">No matching posts found</div>';
        return;
    }

    resultsDropdown.innerHTML = matches
        .slice(0, 8)
        .map(post => `<div class="dropdown-item" data-id="${escapeHTML(post.id)}">${escapeHTML(post.header)}</div>`)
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