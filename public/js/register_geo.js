(function ($) {
    'use strict';

    function initGeoDropdowns() {
        var $country = $('#country');
        var $state = $('#state');
        var $city = $('#city');
        var $timezone = $('#time_zone');
        var $currency = $('#currency_id');

        if (!$country.length || !$country.is('select')) {
            return;
        }

        var dataUrl = $country.data('geo-url') || '/js/geo_locations.json';
        var initialCountry = ($country.data('selected') || '').toString().trim();
        var initialState = ($state.data('selected') || '').toString().trim();
        var initialCity = ($city.data('selected') || '').toString().trim();

        var geoData = {};

        function initSelect2($el, placeholder, allowTags) {
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            $el.select2({
                width: '100%',
                placeholder: placeholder,
                allowClear: true,
                tags: !!allowTags
            });
        }

        function setOptions($el, items, selectedValue, placeholder, allowTags) {
            $el.empty();
            $el.append(new Option('', '', false, false));

            var foundSelected = false;
            items.forEach(function (item) {
                var isSelected = selectedValue && item.toLowerCase() === selectedValue.toLowerCase();
                if (isSelected) {
                    foundSelected = true;
                }
                $el.append(new Option(item, item, isSelected, isSelected));
            });

            if (selectedValue && !foundSelected) {
                $el.append(new Option(selectedValue, selectedValue, true, true));
            }

            initSelect2($el, placeholder, allowTags);
            if (selectedValue) {
                $el.val(selectedValue).trigger('change.select2');
            }
        }

        function autoSelectTimezone(tz) {
            if (!tz || !$timezone.length) {
                return;
            }
            if ($timezone.find('option[value="' + tz + '"]').length > 0) {
                $timezone.val(tz).trigger('change');
            }
        }

        function autoSelectCurrency(currencyHint) {
            if (!currencyHint || !$currency.length) {
                return;
            }
            // Only auto-select currency if user hasn't already picked one
            if ($currency.val()) {
                return;
            }
            var hint = currencyHint.toLowerCase();
            var matchedVal = null;
            $currency.find('option').each(function () {
                var text = ($(this).text() || '').toLowerCase();
                if (text.indexOf(hint) !== -1) {
                    matchedVal = $(this).val();
                    return false;
                }
            });
            if (matchedVal) {
                $currency.val(matchedVal).trigger('change');
            }
        }

        function populateStates(countryName, preselectState, preselectCity) {
            var entry = geoData[countryName];
            var states = entry && entry.states ? Object.keys(entry.states) : [];

            setOptions(
                $state,
                states,
                preselectState || '',
                $state.data('placeholder') || 'Select State / Governorate',
                true
            );

            // Auto-select if there is only one state/region
            if (!preselectState && states.length === 1) {
                $state.val(states[0]).trigger('change.select2');
                populateCities(countryName, states[0], preselectCity);
            } else if (preselectState) {
                populateCities(countryName, preselectState, preselectCity);
            } else {
                setOptions(
                    $city,
                    [],
                    '',
                    $city.data('placeholder') || 'Select City',
                    true
                );
            }
        }

        function populateCities(countryName, stateName, preselectCity) {
            var entry = geoData[countryName];
            var cities = (entry && entry.states && entry.states[stateName]) ? entry.states[stateName] : [];

            setOptions(
                $city,
                cities,
                preselectCity || '',
                $city.data('placeholder') || 'Select City',
                true
            );

            if (!preselectCity && cities.length === 1) {
                $city.val(cities[0]).trigger('change.select2');
            }
        }

        $.getJSON(dataUrl)
            .done(function (data) {
                geoData = data || {};
                var countries = Object.keys(geoData).sort(function (a, b) {
                    return a.localeCompare(b);
                });

                setOptions(
                    $country,
                    countries,
                    initialCountry,
                    $country.data('placeholder') || 'Select Country',
                    true
                );

                if (initialCountry) {
                    populateStates(initialCountry, initialState, initialCity);
                    var entry = geoData[initialCountry];
                    if (entry && entry.tz) {
                        autoSelectTimezone(entry.tz);
                    }
                } else {
                    setOptions($state, [], '', $state.data('placeholder') || 'Select State / Governorate', true);
                    setOptions($city, [], '', $city.data('placeholder') || 'Select City', true);
                }

                $country.off('change.vendifyGeo').on('change.vendifyGeo', function () {
                    var selectedCountry = $(this).val() || '';
                    populateStates(selectedCountry, '', '');

                    var entry = geoData[selectedCountry];
                    if (entry) {
                        if (entry.tz) {
                            autoSelectTimezone(entry.tz);
                        }
                        if (entry.currency) {
                            autoSelectCurrency(entry.currency);
                        }
                    }

                    if ($(this).closest('form').data('validator')) {
                        $(this).valid();
                    }
                });

                $state.off('change.vendifyGeo').on('change.vendifyGeo', function () {
                    var selectedCountry = $country.val() || '';
                    var selectedState = $(this).val() || '';
                    populateCities(selectedCountry, selectedState, '');

                    if ($(this).closest('form').data('validator')) {
                        $(this).valid();
                    }
                });

                $city.off('change.vendifyGeo').on('change.vendifyGeo', function () {
                    if ($(this).closest('form').data('validator')) {
                        $(this).valid();
                    }
                });
            })
            .fail(function () {
                // Fallback: allow free-text entry via Select2 tags if JSON fails to load
                initSelect2($country, $country.data('placeholder') || 'Select Country', true);
                initSelect2($state, $state.data('placeholder') || 'Select State', true);
                initSelect2($city, $city.data('placeholder') || 'Select City', true);
            });
    }

    $(document).ready(function () {
        // Defer slightly so jQuery Steps finishes moving fieldsets before Select2 measures width
        setTimeout(initGeoDropdowns, 150);
    });
})(jQuery);
