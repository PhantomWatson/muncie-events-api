/**
 * Handles in-place editing of locations on the /admin/locations page
 */
class AdminLocations {
    constructor() {
        // Checked merge checkboxes, in the order they were checked. The first one's location is retained.
        this.selected = [];
        this.setupMergeForm();
        this.setupDuplicateNames();

        document.querySelectorAll('tr[data-url]').forEach((row) => {
            row.querySelectorAll('[data-field="name"], [data-field="address"]').forEach((cell) => {
                cell.querySelector('button').addEventListener('click', () => this.showInput(row, cell));
            });

            const neighborhoodCell = row.querySelector('[data-field="neighborhood_id"]');
            neighborhoodCell.querySelector('button')
                .addEventListener('click', () => this.showSelect(row, neighborhoodCell));

            const toggle = row.querySelector('[data-field="autosuggest"] button');
            toggle.addEventListener('click', () => this.toggleAutosuggest(row, toggle));

            const deleteButton = row.querySelector('.js-delete');
            deleteButton.addEventListener('click', () => this.deleteLocation(row, deleteButton));
        });
    }

    /**
     * Filters the list to a location name when one is chosen from the menu of duplicated names
     */
    setupDuplicateNames() {
        const select = document.getElementById('duplicate-names');
        select?.addEventListener('change', () => {
            if (select.value !== '') {
                select.form.submit();
            }
        });
    }

    setupMergeForm() {
        document.querySelectorAll('.js-merge').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                this.selected = this.selected.filter((selected) => selected !== checkbox);
                if (checkbox.checked) {
                    this.selected.push(checkbox);
                }
                this.updateSelection();
            });
        });

        document.getElementById('merge-form').addEventListener('submit', (event) => {
            if (!this.confirmMerge()) {
                event.preventDefault();
            }
        });
    }

    /**
     * Updates row colors, checkbox labels, and the merge button to reflect which locations are selected
     */
    updateSelection() {
        this.selected = this.selected.filter((checkbox) => checkbox.isConnected);

        document.querySelectorAll('.js-merge').forEach((checkbox) => {
            const position = this.selected.indexOf(checkbox);
            const row = checkbox.closest('tr');
            row.classList.toggle('table-danger', position > 0);
            row.classList.toggle('table-success', position === 0);

            // Don't rely on color alone to convey which location will be retained
            let status = '';
            if (position === 0) {
                status = ' (will be retained)';
            } else if (position > 0) {
                status = ' (will be merged and deleted)';
            }
            checkbox.setAttribute('aria-label', `Merge ${checkbox.dataset.name}${status}`);
            checkbox.title = status.trim();
        });

        const hasSelection = this.selected.length > 0;
        document.getElementById('merge-button').hidden = !hasSelection;
        document.getElementById('merge-heading').hidden = hasSelection;
        document.querySelector('#merge-form [name="retain_id"]').value = this.selected[0]?.value ?? '';
    }

    /**
     * @returns {boolean} TRUE if the merge form should be submitted
     */
    confirmMerge() {
        if (this.selected.length < 2) {
            alert('Select at least two locations to merge.');

            return false;
        }

        const {address, name} = this.selected[0].dataset;
        const retained = address ? `${name} (${address})` : name;
        const count = this.selected.length - 1;
        const others = count === 1 ? 'location' : 'locations';

        return confirm(
            `Merge all selected locations into "${retained}", which will be retained?\n\n`
            + `${count} other ${others} will be deleted, and their events will be moved. This cannot be undone.`
        );
    }

    /**
     * Replaces a cell's button with a text input. Enter saves and Escape cancels.
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLElement} cell
     */
    showInput(row, cell) {
        const button = cell.querySelector('button');
        const input = document.createElement('input');
        input.className = 'form-control';
        input.maxLength = 255;
        input.type = 'text';
        input.value = button.dataset.value;
        this.showControl(row, cell, input, button);
    }

    /**
     * Replaces a cell's button with a neighborhood menu. Choosing an option saves and Escape cancels.
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLElement} cell
     */
    showSelect(row, cell) {
        const button = cell.querySelector('button');
        const template = document.getElementById('neighborhood-select');
        const select = template.content.querySelector('select').cloneNode(true);
        select.value = button.dataset.value;

        // Arrowing through a closed menu fires "change" in some browsers, so keyboard users confirm with Enter
        let isUsingKeyboard = false;
        select.addEventListener('keydown', (event) => {
            if (!['Enter', 'Escape', 'Tab'].includes(event.key)) {
                isUsingKeyboard = true;
            }
        });
        select.addEventListener('pointerdown', () => {
            isUsingKeyboard = false;
        });
        select.addEventListener('change', async () => {
            if (!isUsingKeyboard) {
                await this.saveControl(row, cell, select, button);
            }
        });

        this.showControl(row, cell, select, button);
    }

    /**
     * Swaps a form control into a cell in place of its button
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLElement} cell
     * @param {HTMLInputElement|HTMLSelectElement} control
     * @param {HTMLButtonElement} button
     */
    showControl(row, cell, control, button) {
        control.setAttribute('aria-label', cell.dataset.label);
        control.addEventListener('keydown', async (event) => {
            if (control.disabled || event.isComposing) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                cell.replaceChildren(button);
                button.focus();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                await this.saveControl(row, cell, control, button);
            }
        });

        cell.replaceChildren(control);
        control.focus();
    }

    /**
     * Saves the control's value, then restores the button with an indication of success or failure
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLElement} cell
     * @param {HTMLInputElement|HTMLSelectElement} control
     * @param {HTMLButtonElement} button
     */
    async saveControl(row, cell, control, button) {
        const field = cell.dataset.field;
        control.disabled = true;

        let errorMessage = null;
        try {
            const location = await this.save(row, {[field]: control.value});
            // A menu shows the chosen option's name, but its value is an ID
            const text = control instanceof HTMLSelectElement
                ? (location[field] === null ? null : control.selectedOptions[0].text)
                : location[field];
            this.updateButton(cell, button, location[field], text);
            if (field === 'address') {
                this.updateMappable(row, location.is_mappable);
            }
            if (field === 'address' || field === 'name') {
                row.querySelector('.js-merge').dataset[field] = location[field] ?? '';
                this.updateSelection();
            }
            if (field === 'name') {
                row.querySelector('[data-field="autosuggest"] button')
                    .setAttribute('aria-label', `Autosuggest ${location.name}`);
                row.querySelector('.js-delete')
                    .setAttribute('aria-label', `Delete location ${location.name}`);
            }
        } catch (error) {
            errorMessage = error.message;
        }

        // Don't steal focus if the user has moved on to something else while this was saving
        const shouldFocus = [document.body, control].includes(document.activeElement);
        cell.replaceChildren(button, this.createStatusIcon(errorMessage === null));
        if (shouldFocus) {
            button.focus();
        }

        if (errorMessage !== null) {
            this.showError(errorMessage);
        }
    }

    /**
     * @param {HTMLTableRowElement} row
     * @param {HTMLButtonElement} button
     */
    async toggleAutosuggest(row, button) {
        const newValue = button.getAttribute('aria-pressed') !== 'true';
        button.disabled = true;

        try {
            const location = await this.save(row, {autosuggest: newValue});
            button.setAttribute('aria-pressed', String(location.autosuggest));
            button.textContent = location.autosuggest ? '✅' : '❌';
        } catch (error) {
            this.showError(error.message);
        } finally {
            button.disabled = false;
        }
    }

    /**
     * Deletes a location and its events after the user confirms, then removes its row
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLButtonElement} button
     */
    async deleteLocation(row, button) {
        // Read the name from the page, since it may have been edited
        const name = button.getAttribute('aria-label').replace('Delete location ', '');
        const count = Number(button.dataset.eventCount);
        const events = `${count} ${count === 1 ? 'event' : 'events'}`;
        if (!confirm(`Delete the location "${name}" and its ${events}? This cannot be undone.`)) {
            return;
        }

        button.disabled = true;
        try {
            const body = await this.request(button.dataset.url, {method: 'DELETE'});
            if (!body.success) {
                throw new Error('The location could not be deleted. Try reloading the page.');
            }
        } catch (error) {
            button.disabled = false;
            this.showError(error.message);

            return;
        }

        // Keep keyboard users' place in the table
        const neighbor = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        this.updateSelection();
        neighbor?.querySelector('.js-delete')?.focus();
    }

    /**
     * Sends changes to the server and returns the updated location
     *
     * @param {HTMLTableRowElement} row
     * @param {Object} data
     * @returns {Promise<Object>}
     */
    async save(row, data) {
        const body = await this.request(row.dataset.url, {
            body: JSON.stringify(data),
            method: 'PATCH',
        });
        if (!body.location) {
            throw new Error('The change could not be saved. Try reloading the page.');
        }

        return body.location;
    }

    /**
     * Sends an AJAX request and returns the decoded JSON response, throwing an error if it failed
     *
     * @param {string} url
     * @param {Object} options Options for fetch()
     * @returns {Promise<Object>}
     */
    async request(url, options) {
        const response = await fetch(url, {
            ...options,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        // Responses like a redirect to an HTML page (e.g. after being logged out) aren't JSON
        const body = await response.json().catch(() => null);
        if (!response.ok || !body) {
            throw new Error(
                body?.error || body?.message || 'The request failed. Try reloading the page.'
            );
        }

        return body;
    }

    updateButton(cell, button, value, text) {
        const label = cell.dataset.label.toLowerCase();
        button.dataset.value = value ?? '';
        button.setAttribute('aria-label', `Edit ${label}: ${text ?? 'none'}`);

        if (text) {
            button.textContent = text;
        } else {
            const placeholder = document.createElement('em');
            placeholder.textContent = `Add ${label}`;
            button.replaceChildren(placeholder);
        }
    }

    /**
     * Shows whether Google Maps recognizes a location's address, or nothing if that isn't known
     *
     * @param {HTMLTableRowElement} row
     * @param {boolean|null} isMappable
     */
    updateMappable(row, isMappable) {
        const cell = row.querySelector('.js-mappable');
        if (isMappable === null) {
            icon.textContent = '❔';
            icon.setAttribute('title', 'Unknown if this address is mappable');
            cell.replaceChildren(icon);
            return;
        }

        const icon = document.createElement('span');
        icon.textContent = isMappable ? '✅' : '❌';
        icon.setAttribute('title', isMappable ? 'Is mappable' : 'Is not mappable');
        cell.replaceChildren(icon);
    }

    createStatusIcon(isSuccess) {
        const icon = document.createElement('span');
        icon.className = isSuccess ? 'ml-2 text-success' : 'ml-2 text-danger';
        icon.textContent = isSuccess ? '✅' : '❌';
        icon.setAttribute('aria-label', isSuccess ? 'Saved' : 'Not saved');
        icon.setAttribute('role', 'img');

        return icon;
    }

    showError(message) {
        // Wait for the page to repaint, since alert() blocks rendering
        requestAnimationFrame(() => setTimeout(() => alert(message)));
    }
}
