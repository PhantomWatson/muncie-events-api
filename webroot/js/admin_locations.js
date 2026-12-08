/**
 * Handles in-place editing of locations on the /admin/locations page
 */
class AdminLocations {
    constructor() {
        document.querySelectorAll('tr[data-url]').forEach((row) => {
            row.querySelectorAll('[data-field="name"], [data-field="address"]').forEach((cell) => {
                cell.querySelector('button').addEventListener('click', () => this.showInput(row, cell));
            });

            const toggle = row.querySelector('[data-field="autosuggest"] button');
            toggle.addEventListener('click', () => this.toggleAutosuggest(row, toggle));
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
        input.setAttribute('aria-label', cell.dataset.label);

        input.addEventListener('keydown', async (event) => {
            if (input.disabled || event.isComposing) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                cell.replaceChildren(button);
                button.focus();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                await this.saveInput(row, cell, input, button);
            }
        });

        cell.replaceChildren(input);
        input.focus();
    }

    /**
     * Saves the input's value, then restores the button with an indication of success or failure
     *
     * @param {HTMLTableRowElement} row
     * @param {HTMLTableCellElement} cell
     * @param {HTMLInputElement} input
     * @param {HTMLButtonElement} button
     */
    async saveInput(row, cell, input, button) {
        const field = cell.dataset.field;
        input.disabled = true;

        let errorMessage = null;
        try {
            const location = await this.save(row, {[field]: input.value});
            this.updateButton(cell, button, location[field]);
            if (field === 'name') {
                row.querySelector('[data-field="autosuggest"] button')
                    .setAttribute('aria-label', `Autosuggest ${location.name}`);
            }
        } catch (error) {
            errorMessage = error.message;
        }

        // Don't steal focus if the user has moved on to something else while this was saving
        const shouldFocus = [document.body, input].includes(document.activeElement);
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
     * Sends changes to the server and returns the updated location
     *
     * @param {HTMLTableRowElement} row
     * @param {Object} data
     * @returns {Promise<Object>}
     */
    async save(row, data) {
        const response = await fetch(row.dataset.url, {
            body: JSON.stringify(data),
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            method: 'PATCH',
        });

        // Responses like a redirect to an HTML page (e.g. after being logged out) aren't JSON
        const body = await response.json().catch(() => null);
        if (!response.ok || !body?.location) {
            throw new Error(
                body?.error || body?.message || 'The change could not be saved. Try reloading the page.'
            );
        }

        return body.location;
    }

    updateButton(cell, button, value) {
        const label = cell.dataset.label.toLowerCase();
        button.dataset.value = value ?? '';
        button.setAttribute('aria-label', `Edit ${label}: ${value ?? 'none'}`);

        if (value) {
            button.textContent = value;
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
