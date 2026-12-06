/**
 * Adds autocomplete suggestions to the location name fields on the /admin/neighborhoods page
 */
class AdminNeighborhoods {
    /**
     * @param {string} locationsUrl URL of the API endpoint that lists all locations
     */
    constructor(locationsUrl) {
        // Fetch the locations once and share them between every field
        let locationNames = null;
        const getLocationNames = () => {
            locationNames ??= fetch(locationsUrl, {headers: {Accept: 'application/vnd.api+json'}})
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(`Failed to fetch locations: ${response.status}`);
                    }

                    return response.json();
                })
                .then((json) => json.data.map((location) => location.attributes.name))
                .catch((error) => {
                    // Clear the cache so that the next keystroke tries again
                    locationNames = null;
                    console.error(error);

                    return [];
                });

            return locationNames;
        };

        document.querySelectorAll('[data-autocomplete="location"]').forEach((field) => {
            this.setupAutocomplete(field, {
                maxResults: 6,
                source: getLocationNames,
                // The library's "strict" engine builds a regex from the query, which breaks on input like "("
                searchEngine: (query, record) => record.toLowerCase().includes(query) ? record : false,
                threshold: 2,
            });
        });
    }

    setupAutocomplete(field, options) {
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
