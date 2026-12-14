var mailingList = {
    init: function () {
        this.toggleEventTypeOptions();
        this.toggleNeighborhoodOptions();
        this.toggleBasicOptions();
        $('.frequency_options').change(function (event) {
            mailingList.toggleFrequencyOptions();
        });
        $('.category_options').change(function (event) {
            mailingList.toggleEventTypeOptions();
        });
        $('.neighborhood_options').change(function (event) {
            mailingList.toggleNeighborhoodOptions();
        });
        $('.mailing-list-settings-option').change(function (event) {
            mailingList.toggleBasicOptions();
        });

        document.getElementById('MailingListForm').addEventListener('submit', function (event) {
            if (!document.getElementById('settings-custom').checked) {
                return;
            }

            const customFreq = document.getElementById('frequency-custom');
            if (customFreq.checked) {
                const selectedFreq = document.querySelectorAll('#custom_frequency_options input[type=checkbox]:checked');
                if (selectedFreq.length === 0) {
                    event.preventDefault();
                    alert('Please select either "Weekly" or at least one day of the week.');
                }
            }

            const customCategories = document.getElementById('event-categories-custom');
            if (customCategories.checked) {
                const selectedCategories = document.querySelectorAll('#custom_event_type_options input[type=checkbox]:checked');
                if (selectedCategories.length === 0) {
                    event.preventDefault();
                    alert('Please select at least one event category.');
                }
            }

            const customNeighborhoods = document.getElementById('event-neighborhoods-custom');
            if (customNeighborhoods.checked) {
                const selectedNeighborhoods = document.querySelectorAll('#custom_neighborhood_options input[type=checkbox]:checked');
                if (selectedNeighborhoods.length === 0) {
                    event.preventDefault();
                    alert('Please select at least one neighborhood.');
                }
            }
        });
    },

    toggleFrequencyOptions: function () {
        if ($('#frequency-custom').is(':checked')) {
            $('#custom_frequency_options').slideDown(300);
        } else {
            $('#custom_frequency_options').slideUp(300);
        }
    },

    toggleEventTypeOptions: function () {
        if ($('#event-categories-custom').is(':checked')) {
            $('#custom_event_type_options').slideDown(300);
        } else {
            $('#custom_event_type_options').slideUp(300);
        }
    },

    toggleNeighborhoodOptions: function () {
        if ($('#event-neighborhoods-custom').is(':checked')) {
            $('#custom_neighborhood_options').slideDown(300);
        } else {
            $('#custom_neighborhood_options').slideUp(300);
        }
    },

    toggleBasicOptions: function () {
        mailingList.toggleFrequencyOptions();
        if ($('#settings-custom').is(':checked')) {
            $('#custom_options').slideDown(300);
        } else {
            $('#custom_options').slideUp(300);
        }
    }
};
