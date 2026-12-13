/**
 * Manages the location fields of the event form
 *
 * When the location name matches existing locations, the user picks one by its address. Otherwise, the address and
 * neighborhood fields describe a new location, which is created when the form is submitted.
 */
class EventLocationFields {
    /**
     * @param {Object} options
     * @param {boolean} options.isResubmission TRUE if the form is being shown again after a submission
     * @param {string} options.lookupUrl URL that returns the locations with a given name
     * @param {Object[]} options.matches Locations matching the name that the form was loaded with
     * @param {string[]} options.names Location names to suggest
     * @param {string} options.neighborhoodLookupUrl URL that returns the neighborhood that an address is in
     * @param {number|null} options.selectedId ID of the location that the form was loaded with
     */
    constructor({isResubmission, lookupUrl, matches, names, neighborhoodLookupUrl, selectedId}) {
        this.lookupUrl = lookupUrl;
        this.neighborhoodLookupUrl = neighborhoodLookupUrl;
        this.addressInput = document.getElementById('EventAddress');
        this.addressLabel = document.querySelector('#eventform_address > label');
        this.addressSelect = document.getElementById('event-location-id');
        this.loadingIndicator = document.getElementById('location-loading');
        this.nameInput = document.getElementById('location');
        this.neighborhoodRow = document.getElementById('eventform_neighborhood');
        this.neighborhoodSelect = document.getElementById('event-neighborhood');
        this.status = document.getElementById('location-status');

        // The neighborhood chosen for a new location, remembered while an existing location is shown
        this.newNeighborhoodId = this.neighborhoodSelect.value;
        // The name that the fields currently reflect, and a counter used to ignore outdated lookups
        this.resolvedName = null;
        this.lookupCount = 0;
        // The address that the neighborhood was last looked up for, a timer for looking it up after typing stops,
        // and a counter used to ignore outdated neighborhood lookups
        this.lastNeighborhoodAddress = '';
        this.neighborhoodLookupCount = 0;
        this.neighborhoodLookupTimer = null;

        this.setupAutocomplete(names);
        this.setupListeners();
        this.initialize(matches, selectedId, isResubmission);
    }

    initialize(matches, selectedId, isResubmission) {
        this.setAddressMaxLength();
        const name = this.nameInput.value.trim();
        if (this.isVirtual() || name === '') {
            this.neighborhoodRow.hidden = this.isVirtual();

            return;
        }

        this.resolvedName = name;
        if (matches.length) {
            // This address belongs to the existing location, so don't carry it over to another one
            if (!isResubmission) {
                this.addressInput.value = '';
            }
            this.showExisting(matches, selectedId);
        } else {
            this.showNew();
        }
    }

    setupListeners() {
        this.addressSelect.addEventListener('change', () => {
            // A lone location without a neighborhood leaves the menu enabled for the user to choose one
            if (this.neighborhoodSelect.disabled) {
                this.showSelectedNeighborhood();
            }
        });
        this.nameInput.addEventListener('blur', () => this.lookUp());
        this.nameInput.addEventListener('input', () => {
            if (this.nameInput.value.trim() !== this.resolvedName) {
                this.reset();
            }
        });
        this.neighborhoodSelect.addEventListener('change', () => {
            this.newNeighborhoodId = this.neighborhoodSelect.value;
        });
        this.addressInput.addEventListener('blur', () => this.lookUpNeighborhood());
        this.addressInput.addEventListener('input', () => {
            clearTimeout(this.neighborhoodLookupTimer);
            this.neighborhoodLookupTimer = setTimeout(() => this.lookUpNeighborhood(), 3000);
        });
        document.getElementById('is-virtual').addEventListener('change', () => {
            // A URL isn't an address and vice versa
            this.addressInput.value = '';
            this.reset();
            this.setAddressMaxLength();
            this.neighborhoodRow.hidden = this.isVirtual();
        });
    }

    setupAutocomplete(names) {
        const resultsContainerId = `${this.nameInput.id}-results`;
        const hideResults = () => {
            document.getElementById(resultsContainerId).replaceChildren();
            document.removeEventListener('click', hideResults);
        };
        this.nameInput.addEventListener('autoComplete', () => {
            document.addEventListener('click', hideResults);
        });

        new autoComplete({
            data: {
                cache: false,
                src: async () => names,
            },
            debounce: 100,
            maxResults: 6,
            noResults: () => {},
            onSelection: (feedback) => {
                this.nameInput.value = feedback.selection.value;
                hideResults();
                this.lookUp();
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
                destination: this.nameInput,
                element: 'ul',
                position: 'afterend',
                render: true,
            },
            // The library's "strict" engine builds a regex from the query, which breaks on input like "("
            searchEngine: (query, record) => record.toLowerCase().includes(query.toLowerCase()) ? record : false,
            selector: `#${this.nameInput.id}`,
            threshold: 2,
        });
    }

    /**
     * Finds the locations matching the entered name and switches to the appropriate mode
     */
    async lookUp() {
        const name = this.nameInput.value.trim();
        if (this.isVirtual() || name === '' || name === this.resolvedName) {
            return;
        }

        if (name.toLowerCase() === 'virtual event') {
            document.getElementById('is-virtual').click();

            return;
        }

        this.reset();
        this.resolvedName = name;
        const lookupNumber = this.lookupCount;
        this.loadingIndicator.hidden = false;

        let locations = null;
        try {
            const response = await fetch(`${this.lookupUrl}?${new URLSearchParams({name})}`, {
                headers: {'Accept': 'application/json'},
            });
            if (!response.ok) {
                throw new Error(`Location lookup failed with status ${response.status}`);
            }
            locations = (await response.json()).locations;
        } catch (error) {
            console.error(error);
        }

        // The name has changed since this lookup started
        if (lookupNumber !== this.lookupCount) {
            return;
        }

        this.loadingIndicator.hidden = true;
        if (locations === null) {
            this.resolvedName = null;
            this.status.textContent = '';
            console.error('This location could not be looked up. It will be checked when you submit.');
        } else if (locations.length) {
            this.nameInput.value = locations[0].name;
            this.resolvedName = locations[0].name;
            this.showExisting(locations);
        } else {
            this.showNew();
        }
    }

    /**
     * Selects the neighborhood that the entered address is in, if this is the address of a new location
     */
    async lookUpNeighborhood() {
        clearTimeout(this.neighborhoodLookupTimer);

        const address = this.addressInput.value.trim();
        const isNewLocation = !this.isVirtual()
            && !this.addressInput.disabled
            && !this.addressInput.hidden
            && !this.neighborhoodSelect.disabled;
        if (!isNewLocation || address === '' || address === this.lastNeighborhoodAddress) {
            return;
        }

        this.lastNeighborhoodAddress = address;
        const lookupNumber = ++this.neighborhoodLookupCount;
        let neighborhoodName = null;
        try {
            const response = await fetch(`${this.neighborhoodLookupUrl}?${new URLSearchParams({address})}`, {
                headers: {'Accept': 'application/json'},
            });
            if (!response.ok) {
                throw new Error(`Neighborhood lookup failed with status ${response.status}`);
            }
            neighborhoodName = (await response.json()).neighborhood;
        } catch (error) {
            console.error(error);

            return;
        }

        // The address has changed since this lookup started, or the form is no longer for a new location
        if (
            !neighborhoodName
            || lookupNumber !== this.neighborhoodLookupCount
            || this.addressInput.value.trim() !== address
            || this.neighborhoodSelect.disabled
        ) {
            return;
        }

        const option = Array.from(this.neighborhoodSelect.options)
            .find((option) => option.text.includes(neighborhoodName));
        if (option) {
            this.neighborhoodSelect.value = option.value;
            this.newNeighborhoodId = option.value;
        }
    }

    /**
     * Returns to the state where it isn't known whether the name belongs to an existing location
     */
    reset() {
        this.lookupCount++;
        this.resolvedName = null;
        this.loadingIndicator.hidden = true;
        this.status.textContent = '';
        this.addressInput.disabled = false;
        this.addressInput.hidden = false;
        this.addressLabel.htmlFor = this.addressInput.id;
        this.addressSelect.disabled = true;
        this.addressSelect.hidden = true;
        this.addressSelect.replaceChildren();
        this.neighborhoodSelect.disabled = false;
        this.neighborhoodSelect.value = this.newNeighborhoodId;
    }

    /**
     * "Existing location" mode, in which the user chooses a location by its address
     *
     * If the only matching location is missing an address or neighborhood, the user can provide it
     *
     * @param {Object[]} locations
     * @param {number|null} selectedId
     */
    showExisting(locations, selectedId = null) {
        const onlyLocation = locations.length === 1 ? locations[0] : null;
        const hasAddresses = locations.some((location) => location.address?.trim());
        const options = !hasAddresses ? [] : locations
            .map((location) => ({address: location.address?.trim() ?? '', location}))

            // Show blank address first (better than defaulting to a maybe-wrong address)
            .sort((a, b) => Number(a.address !== '') - Number(b.address !== ''))

            .map(({address, location}) => {
                const option = new Option(address || '(No specific address)', location.id);
                option.dataset.neighborhoodId = location.neighborhood_id ?? '';
                option.selected = location.id === selectedId;

                return option;
            });

        if (options.length) {
            this.addressSelect.replaceChildren(...options);
            this.addressSelect.disabled = false;
            this.addressSelect.hidden = false;
            this.addressLabel.htmlFor = this.addressSelect.id;
            this.addressInput.disabled = true;
            this.addressInput.hidden = true;
        } else if (!onlyLocation) {
            // None of these locations have addresses, and there's no telling which one an entered address belongs to
            this.addressInput.disabled = true;
            this.addressInput.value = '';
        }

        if (onlyLocation && !onlyLocation.neighborhood_id) {
            return;
        }
        this.neighborhoodSelect.disabled = true;
        if (options.length) {
            this.showSelectedNeighborhood();
        } else {
            this.neighborhoodSelect.value = locations[0].neighborhood_id ?? '';
        }
    }

    /**
     * "Creating a new location" mode
     */
    showNew() {
        this.status.textContent = '';
    }

    /**
     * The address field holds a URL for virtual events, which can be longer than a street address
     */
    setAddressMaxLength() {
        this.addressInput.maxLength = this.isVirtual() ? 255 : 100;
    }

    showSelectedNeighborhood() {
        this.neighborhoodSelect.value = this.addressSelect.selectedOptions[0].dataset.neighborhoodId;
    }

    isVirtual() {
        return document.getElementById('is-virtual').checked;
    }
}
