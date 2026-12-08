/**
 * Handles in-place editing of locations on the /admin/locations page
 */
class AdminLocations {
    constructor() {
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
     * Replaces a cell's button with a text input. Enter saves and Escape cancels.
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLTableCellElement} cell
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
     * @param {HTMLTableCellElement} cell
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
     * @param {HTMLTableCellElement} cell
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
     * @param {HTMLTableCellElement} cell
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
