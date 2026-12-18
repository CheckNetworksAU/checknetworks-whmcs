/*
 * The Check Networks order form (#5734), on a Check Networks product's
 * Configure page. hooks.php puts it there with window.cnOrderForm =
 * {endpoint, pid, fields: {name: custom field id}}. It adds an address
 * search above Location ID and Service Address ID, which qualifies the
 * address, and a number picker above Number Hold. The fields stay as they
 * are, so the order works without the script.
 */
(function () {
    'use strict';
    var cfg = window.cnOrderForm;
    if (!cfg) {
        return;
    }

    function input(name) {
        var id = cfg.fields[name];
        return id ? document.getElementById('customfield' + id) : null;
    }

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    function call(action, params, post) {
        var query = new URLSearchParams({action: action, pid: String(cfg.pid)});
        var options = {credentials: 'same-origin', headers: {Accept: 'application/json'}};
        if (!post) {
            Object.keys(params || {}).forEach(function (k) {
                if (params[k] !== null && params[k] !== undefined) {
                    query.set(k, params[k]);
                }
            });
        } else {
            options.method = 'POST';
            options.body = new URLSearchParams(params);
        }
        return fetch(cfg.endpoint + '?' + query.toString(), options).then(function (r) {
            return r.json().then(function (body) {
                if (!r.ok) {
                    throw new Error(body.error || 'The lookup failed. Try again.');
                }
                return body;
            });
        });
    }

    function panel(before) {
        var box = el('div', {'class': 'cn-order-form well well-sm', style: 'margin-bottom:10px'});
        before.parentNode.insertBefore(box, before);
        return box;
    }

    // An address search that fills a field: the location id for a data
    // service, or the G-NAF id for a voice service's emergency address.
    function addressSearch(target, kind) {
        var box = panel(target);
        box.appendChild(el('label', {}, kind === 'loc' ? 'Find the service address' : 'Find the address where the service is used'));
        var search = el('input', {type: 'text', 'class': 'form-control', placeholder: 'Start typing the street address', autocomplete: 'off'});
        var list = el('div', {'class': 'list-group', style: 'margin:6px 0 0'});
        var status = el('div', {'class': 'help-block', role: 'status', 'aria-live': 'polite'});
        box.appendChild(search);
        box.appendChild(list);
        box.appendChild(status);
        var timer = null;

        search.addEventListener('input', function () {
            clearTimeout(timer);
            var q = search.value.trim();
            if (q.length < 4) {
                list.innerHTML = '';
                return;
            }
            timer = setTimeout(function () {
                call('addresses', {q: q}).then(function (body) {
                    list.innerHTML = '';
                    (body.results || []).forEach(function (match) {
                        var item = el('button', {type: 'button', 'class': 'list-group-item'}, match.label);
                        item.addEventListener('click', function () { choose(match); });
                        list.appendChild(item);
                    });
                    status.textContent = body.results && body.results.length ? '' : 'No address found. Check the spelling, or type less of it.';
                }).catch(function (e) { status.textContent = e.message; });
            }, 300);
        });

        function choose(match) {
            list.innerHTML = '';
            search.value = match.label;
            if (kind === 'gnaf') {
                target.value = match.gnafId || '';
                status.textContent = match.gnafId ? 'Address chosen.' : 'That address cannot be used; choose another.';
                return;
            }
            status.textContent = 'Checking what is available at this address…';
            call('qualify', {gnaf: match.gnafId, loc: match.locId}).then(function (body) {
                target.value = body.locId || '';
                if (!body.locId || !body.serviceable) {
                    status.textContent = 'This address cannot have a service yet. Contact us to check it.';
                } else if (body.planAvailable === false) {
                    status.textContent = 'This plan is not available at this address. Available: ' + body.plans.join(', ') + '.';
                } else {
                    status.textContent = 'This plan is available at this address.';
                }
            }).catch(function (e) { status.textContent = e.message; });
        }
    }

    function numberPicker(target) {
        var area = input('Number Area');
        var box = panel(target);
        box.appendChild(el('label', {}, 'Choose your number'));
        var find = el('button', {type: 'button', 'class': 'btn btn-default btn-sm', style: 'margin-left:8px'}, 'Show Numbers');
        var list = el('div', {'class': 'list-group', style: 'margin:6px 0 0'});
        var status = el('div', {'class': 'help-block', role: 'status', 'aria-live': 'polite'});
        box.appendChild(find);
        box.appendChild(list);
        box.appendChild(status);

        find.addEventListener('click', function () {
            status.textContent = 'Finding numbers…';
            call('numbers', {area: area ? area.value : null}).then(function (body) {
                list.innerHTML = '';
                (body.results || []).forEach(function (offer) {
                    var label = offer.number === offer.lastNumber ? offer.number : offer.number + ' to ' + offer.lastNumber;
                    var item = el('button', {type: 'button', 'class': 'list-group-item'}, label);
                    item.addEventListener('click', function () { pick(offer, label); });
                    list.appendChild(item);
                });
                status.textContent = body.results && body.results.length ? '' : 'No numbers are free in that area. Try another.';
            }).catch(function (e) { status.textContent = e.message; });
        });

        function pick(offer, label) {
            list.innerHTML = '';
            if (!offer.holdable) {
                target.value = offer.offerId ? 'offer:' + offer.offerId : '';
                status.textContent = 'You chose ' + label + '.';
                return;
            }
            status.textContent = 'Holding ' + label + '…';
            call('hold', {number: offer.number}, true).then(function (held) {
                target.value = held.holdId;
                status.textContent = label + ' is held for you for 24 hours.';
            }).catch(function (e) { status.textContent = e.message; });
        }
    }

    var loc = input('Location ID');
    if (loc) {
        addressSearch(loc, 'loc');
    }
    var gnaf = input('Service Address ID');
    if (gnaf) {
        addressSearch(gnaf, 'gnaf');
    }
    var hold = input('Number Hold');
    if (hold) {
        numberPicker(hold);
    }
})();
