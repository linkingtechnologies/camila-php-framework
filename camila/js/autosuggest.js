/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani

   Camila PHP Framework is free software; you can redistribute it and/or modify
   it under the terms of the GNU General Public License as published by
   the Free Software Foundation; either version 2 of the License, or
   (at your option) any later version.

   Camila PHP Framework is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details. */

/*
 * Suggestions under a text field.
 *
 * camila_autosuggest(id, options)
 *   url       the address to ask, ending with "?" or "&": "input=..." is added to it;
 *             or a function that gets the encoded text and returns the address.
 *   onSelect  called with the chosen result, after its value is in the field.
 *   minchars  characters to type before asking (2).
 *   delay     milliseconds to wait after the last key (100).
 *   max       suggestions shown (5).
 *
 * The address answers {"results": [{"id": ..., "value": ..., "info": ...}]}.
 */
function camila_autosuggest(id, options) {
    'use strict';

    var field = document.getElementById(id);
    if (!field) {
        return;
    }

    var minchars = options.minchars || 2;
    var delay = options.delay || 100;
    var max = options.max || 5;
    var results = [];
    var active = -1;
    var timer = null;
    var request = 0; // only the answer to the last question is shown

    var list = document.createElement('ul');
    list.id = id + '_suggestions';
    list.className = 'camila-autosuggest';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    document.body.appendChild(list);

    field.setAttribute('autocomplete', 'off');
    field.setAttribute('role', 'combobox');
    field.setAttribute('aria-autocomplete', 'list');
    field.setAttribute('aria-controls', list.id);
    field.setAttribute('aria-expanded', 'false');

    function close() {
        clearTimeout(timer);
        request++;
        results = [];
        active = -1;
        list.hidden = true;
        list.textContent = '';
        field.setAttribute('aria-expanded', 'false');
        field.removeAttribute('aria-activedescendant');
    }

    function place() {
        var box = field.getBoundingClientRect();
        list.style.left = box.left + 'px';
        list.style.top = box.bottom + 'px';
        list.style.minWidth = box.width + 'px';
    }

    function highlight(index) {
        active = index;
        Array.prototype.forEach.call(list.children, function (item, i) {
            item.setAttribute('aria-selected', i === index ? 'true' : 'false');
        });
        if (index < 0) {
            field.removeAttribute('aria-activedescendant');
        } else {
            field.setAttribute('aria-activedescendant', list.children[index].id);
        }
    }

    function choose(index) {
        var result = results[index];
        field.value = result.value;
        close();
        if (typeof options.onSelect === 'function') {
            options.onSelect(result);
        }
    }

    function addText(item, className, text) {
        var span = document.createElement('span');
        span.className = className;
        span.textContent = text;
        item.appendChild(span);
    }

    function show(found) {
        close();
        results = found.slice(0, max);
        results.forEach(function (result, i) {
            var item = document.createElement('li');
            item.id = list.id + '_' + i;
            item.setAttribute('role', 'option');
            addText(item, 'camila-autosuggest-value', result.value);
            if (result.info && String(result.info).trim() !== '') {
                addText(item, 'camila-autosuggest-info', result.info);
            }
            // mousedown comes before the field loses the focus
            item.addEventListener('mousedown', function (event) {
                event.preventDefault();
                choose(i);
            });
            item.addEventListener('mousemove', function () {
                highlight(i);
            });
            list.appendChild(item);
        });
        if (results.length) {
            place();
            list.hidden = false;
            field.setAttribute('aria-expanded', 'true');
            highlight(-1);
        }
    }

    function ask() {
        var asked = ++request;
        var text = encodeURIComponent(field.value);
        var url = typeof options.url === 'function' ? options.url(text) : options.url + 'input=' + text;

        fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (data) {
                if (asked === request && document.activeElement === field) {
                    show(data.results || []);
                }
            })
            .catch(function (error) {
                console.error('camila_autosuggest: ' + error.message);
            });
    }

    field.addEventListener('input', function () {
        close();
        if (field.value.length >= minchars) {
            timer = setTimeout(ask, delay);
        }
    });

    field.addEventListener('keydown', function (event) {
        if (list.hidden) {
            return;
        }
        var count = results.length;
        if (event.key === 'ArrowDown') {
            highlight((active + 1) % count);
        } else if (event.key === 'ArrowUp') {
            highlight(active <= 0 ? count - 1 : active - 1);
        } else if (event.key === 'Enter' && active >= 0) {
            choose(active);
        } else if (event.key === 'Escape') {
            close();
        } else {
            return; // Enter with nothing highlighted still sends the form
        }
        event.preventDefault();
    });

    field.addEventListener('blur', close);
    window.addEventListener('resize', close);
    window.addEventListener('scroll', function () {
        if (!list.hidden) {
            place();
        }
    }, true);
}
