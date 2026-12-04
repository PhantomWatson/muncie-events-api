/**
 * Adds autocomplete suggestions to the tag name and location name fields on the /admin/regions page
 */
class AdminRegions {
    constructor(locationNames) {
        document.querySelectorAll('[data-autocomplete="tag"]').forEach((field) => {
            this.setupAutocomplete(field, {
                maxResults: 10,
                source: async (query) => {
                    const response = await fetch(`/admin/tags/autocomplete.json?term=${encodeURIComponent(query)}`);
                    const data = await response.json();

                    return (data.tags || []).map((tag) => tag.name);
                },
                // The server has already filtered these results
                searchEngine: (query, record) => record,
                threshold: 3,
            });
        });

        document.querySelectorAll('[data-autocomplete="location"]').forEach((field) => {
            this.setupAutocomplete(field, {
                maxResults: 6,
                source: async () => locationNames,
                // The library's "strict" engine builds a regex from the query, which breaks on input like "("
                searchEngine: (query, record) => record.toLowerCase().includes(query) ? record : false,
                threshold: 2,
            });
        });
    }

    setupAutocomplete(field, options) {
        console.log('set up autocomplete for', field, options);
        const resultsContainerId = `${field.id}-results`;
        const hideResults = () => {
            document.getElementById(resultsContainerId).replaceChildren();
            document.removeEventListener('click', hideResults);
        };
        field.addEventListener('autoComplete', () => {
            document.addEventListener('click', hideResults);
        });

        new autoComplete({
            data: {
                cache: false,
                src: async () => options.source(field.value.trim()),
            },
            debounce: 300,
            maxResults: options.maxResults,
            onSelection: (feedback) => {
                field.value = feedback.selection.value;
                hideResults();
            },
            resultItem: {
                // Use textContent because these names are user-submitted
                content: (data, element) => {
                    element.textContent = data.match;
                },
                element: 'li',
            },
            resultsList: {
                container: (element) => {
                    element.setAttribute('id', resultsContainerId);
                },
                destination: field,
                element: 'ul',
                position: 'afterend',
                render: true,
            },
            searchEngine: options.searchEngine,
            selector: `#${field.id}`,
            threshold: options.threshold,
        });
    }
}
