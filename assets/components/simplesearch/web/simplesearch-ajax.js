(function () {
    'use strict';

    function init(form) {
        if (form.dataset.simplesearchAjax !== '1' || form.dataset.ajaxBound === '1') return;
        form.dataset.ajaxBound = '1';

        var input = form.querySelector('input[type="text"], input[type="search"]');
        if (!input) return;

        var delay = Math.max(0, parseInt(form.dataset.ajaxDelay || '250', 10));
        var minChars = Math.max(1, parseInt(form.dataset.ajaxMinChars || '3', 10));
        var selector = form.dataset.ajaxResultsSelector || '[data-simplesearch-results]';
        var offsetIndex = form.dataset.ajaxOffsetIndex || 'simplesearch_offset';
        var timer;
        var request;

        function search() {
            var value = input.value.trim();
            if (value.length < minChars || !document.querySelector(selector)) return;

            if (request) request.abort();
            request = new AbortController();

            var method = (form.method || 'get').toUpperCase();
            var url = new URL(form.action || window.location.href, window.location.href);
            var options = { method: method, credentials: 'same-origin', signal: request.signal };

            if (method === 'GET') {
                var params = new URLSearchParams(url.search);
                new FormData(form).forEach(function (value, key) { params.set(key, value); });
                params.delete(offsetIndex);
                url.search = params.toString();
            } else {
                var body = new FormData(form);
                body.delete(offsetIndex);
                options.body = body;
            }

            form.dispatchEvent(new CustomEvent('simplesearch:loading', { bubbles: true }));
            fetch(url.toString(), options)
                .then(function (response) {
                    if (!response.ok) throw new Error('Search request failed: ' + response.status);
                    return response.text();
                })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var incoming = doc.querySelector(selector);
                    var current = document.querySelector(selector);
                    if (!incoming || !current) return;
                    current.innerHTML = incoming.innerHTML;
                    current.dispatchEvent(new CustomEvent('simplesearch:updated', { bubbles: true, detail: { query: value } }));
                    form.dispatchEvent(new CustomEvent('simplesearch:updated', { bubbles: true, detail: { query: value } }));
                })
                .catch(function (error) {
                    if (error.name !== 'AbortError') form.dispatchEvent(new CustomEvent('simplesearch:error', { bubbles: true, detail: { error: error } }));
                });
        }

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(search, delay);
        });
        form.addEventListener('submit', function (event) {
            if (!document.querySelector(selector)) return;
            event.preventDefault();
            window.clearTimeout(timer);
            search();
        });
    }

    function start() {
        document.querySelectorAll('.simplesearch-search-form[data-simplesearch-ajax="1"]').forEach(init);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
}());
