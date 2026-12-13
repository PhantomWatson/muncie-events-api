/**
 * Manages the location fields of the event form
 *
 * When the location name matches existing locations, the user picks one by its address. Otherwise, the address and
 * neighborhood fields describe a new location, which is created when the form is submitted.
 */
// The value of the address menu's option for entering an address that none of the existing locations have
const NEW_ADDRESS_VALUE = 'new';
const BLANK_ADDRESS_SELECT_LABEL = '(No specific address)'

class EventLocationFields {
    /**
     * @param {Object} options
     * @param {boolean} options.isResubmission TRUE if the form is being shown again after a submission
     * @param {string} options.lookupUrl URL that returns the locations with a given name
     * @param {Object[]} options.matches Locations matching the name that the form was loaded with
     * @param {string[]} options.names Location names to suggest
     * @param {string} options.neighborhoodLookupUrl URL that returns the neighborhood that an address is in
     * @param {number|string|null} options.selectedId ID of the location that the form was loaded with, or the new
     *     address option's value if the form was submitted with that selected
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

        // The existing locations that the address menu is choosing between
        this.locations = [];

        // Whether the menu has the new address option selected
        this.isNewAddress = false;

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
            this.updateSelection();
            if (this.isNewAddress) {
                this.addressInput.focus();
            }
        });
        this.nameInput.addEventListener('blur', () => this.lookUp());
        this.nameInput.addEventListener('input', () => {
            if (this.nameInput.value.trim() !== this.resolvedName) {
                this.reset();
            }
        });
        this.neighborhoodSelect.addEventListener('change', () => {
            // Mark this as a neighborhood selection for a new location if this is a new address
            // or if there are no matching existing locations
            if (this.isNewAddress || !this.locations.length) {
                this.newNeighborhoodId = this.neighborhoodSelect.value;
            }
        });
        this.addressInput.addEventListener('blur', () => this.lookUpNeighborhood());
        this.addressInput.addEventListener('input', () => {
            this.validateNewAddress();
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
        this.locations = [];
        this.isNewAddress = false;
        this.addressInput.disabled = false;
        this.addressInput.hidden = false;
        this.addressInput.removeAttribute('aria-label');
        this.addressInput.setCustomValidity('');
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
     * Every matching location is offered, including those without an address. The menu's last option lets the user
     * enter an address that none of the locations have, which creates a new location. If the only matching location is
     * missing a neighborhood, the user can provide it.
     *
     * @param {Object[]} locations
     * @param {number|string|null} selectedId
     */
    showExisting(locations, selectedId = null) {
        // A location without an address is a valid choice, so every location is offered, blank ones first
        const options = locations
            .map((location) => ({address: location.address?.trim() ?? '', location}))

            // Show blank address first (better than defaulting to a maybe-wrong address)
            .sort((a, b) => Number(a.address !== '') - Number(b.address !== ''))

            .map(({address, location}) => {
                const option = new Option(address || BLANK_ADDRESS_SELECT_LABEL, location.id);
                option.dataset.neighborhoodId = location.neighborhood_id ?? '';
                option.selected = location.id === selectedId;

                return option;
            });
        const newAddressOption = new Option('Enter an address...', NEW_ADDRESS_VALUE);
        newAddressOption.selected = selectedId === NEW_ADDRESS_VALUE;

        this.locations = locations;
        this.addressSelect.replaceChildren(...options, newAddressOption);
        this.addressSelect.disabled = false;
        this.addressSelect.hidden = false;
        this.addressLabel.htmlFor = this.addressSelect.id;
        this.updateSelection();
    }

    /**
     * Updates the address and neighborhood fields to match the option selected in the address menu
     */
    updateSelection() {
        const wasNewAddress = this.isNewAddress;
        const selected = this.addressSelect.selectedOptions[0];
        this.isNewAddress = selected.value === NEW_ADDRESS_VALUE;
        this.addressInput.disabled = !this.isNewAddress;
        this.addressInput.hidden = !this.isNewAddress;
        if (this.isNewAddress) {
            this.addressInput.setAttribute('aria-label', 'New address');
            this.neighborhoodSelect.disabled = false;
            this.neighborhoodSelect.value = this.newNeighborhoodId;
            this.validateNewAddress();

            return;
        }

        this.addressInput.removeAttribute('aria-label');
        this.addressInput.setCustomValidity('');

        // A lone location without a neighborhood leaves the menu enabled for the user to choose one
        const canChooseNeighborhood = this.locations.length === 1 && !this.locations[0].neighborhood_id;
        this.neighborhoodSelect.disabled = !canChooseNeighborhood;
        if (!canChooseNeighborhood || wasNewAddress) {
            this.neighborhoodSelect.value = selected.dataset.neighborhoodId;
        }
    }

    /**
     * Prevents the form from being submitted if the address entered for a new location is already used by a location
     * with the same name, including if it's blank and one of them has no address
     */
    validateNewAddress() {
        const address = this.addressInput.value.trim().toLowerCase();
        const isDuplicate = this.isNewAddress
            && this.locations.some((location) => (location.address ?? '').trim().toLowerCase() === address);
        let message = '';
        if (isDuplicate) {
            message = address === ''
                ? 'Enter an address or select "' + BLANK_ADDRESS_SELECT_LABEL + '".'
                : 'A location with this name and address already exists. Please select it from the address options.';
        }
        this.addressInput.setCustomValidity(message);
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

    isVirtual() {
        return document.getElementById('is-virtual').checked;
    }
}
