(function () {
    'use strict';

    var body = document.body;
    if (!body || body.dataset.authenticated !== '1') {
        return;
    }

    var apiBase = body.dataset.apiBase || '/api';
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = meta ? meta.getAttribute('content') || '' : '';
    var form = document.getElementById('note-form');
    var titleInput = document.getElementById('note-title');
    var bodyInput = document.getElementById('note-body');
    var list = document.getElementById('note-list');
    var emptyState = document.getElementById('note-empty');
    var statusEl = document.getElementById('note-status');

    function setStatus(message, kind) {
        if (!statusEl) {
            return;
        }
        statusEl.textContent = message || '';
        statusEl.className = 'status' + (kind ? ' status-' + kind : '');
    }

    function request(method, path, payload) {
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        };
        if (payload !== undefined) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(payload);
        }
        if (method !== 'GET') {
            options.headers['X-CSRF-Token'] = csrfToken;
        }
        return fetch(apiBase + path, options).then(function (response) {
            if (response.status === 204) {
                return null;
            }
            return response.text().then(function (text) {
                var data = null;
                if (text) {
                    try {
                        data = JSON.parse(text);
                    } catch (error) {
                        data = null;
                    }
                }
                if (!response.ok) {
                    var message = data && data.error && data.error.message
                        ? data.error.message
                        : 'Request failed with status ' + response.status + '.';
                    if (response.status === 401) {
                        message = 'Your session has expired. Reload the page to sign in again.';
                    }
                    throw new Error(message);
                }
                return data;
            });
        });
    }

    function renderNote(note) {
        var item = document.createElement('li');
        item.className = 'note';

        var header = document.createElement('div');
        header.className = 'note-header';

        var title = document.createElement('h3');
        title.textContent = note.title;

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-danger btn-sm';
        remove.textContent = 'Delete';
        remove.addEventListener('click', function () {
            deleteNote(note.id, remove);
        });

        header.appendChild(title);
        header.appendChild(remove);
        item.appendChild(header);

        if (note.body) {
            var text = document.createElement('p');
            text.className = 'note-body';
            text.textContent = note.body;
            item.appendChild(text);
        }

        var metaRow = document.createElement('p');
        metaRow.className = 'note-meta';
        metaRow.textContent = 'Updated ' + note.updated_at;
        item.appendChild(metaRow);

        return item;
    }

    function loadNotes() {
        if (!list) {
            return Promise.resolve();
        }
        return request('GET', '/notes').then(function (result) {
            var notes = result && result.data ? result.data : [];
            list.textContent = '';
            notes.forEach(function (note) {
                list.appendChild(renderNote(note));
            });
            if (emptyState) {
                emptyState.hidden = notes.length !== 0;
            }
        }).catch(function (error) {
            setStatus(error.message, 'error');
        });
    }

    function deleteNote(id, button) {
        button.disabled = true;
        request('DELETE', '/notes/' + encodeURIComponent(id)).then(function () {
            setStatus('Note deleted.', 'ok');
            return loadNotes();
        }).catch(function (error) {
            button.disabled = false;
            setStatus(error.message, 'error');
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var title = titleInput.value.trim();
            var text = bodyInput.value.trim();
            if (!title) {
                setStatus('A title is required.', 'error');
                titleInput.focus();
                return;
            }
            var submit = form.querySelector('button[type="submit"]');
            if (submit) {
                submit.disabled = true;
            }
            request('POST', '/notes', { title: title, body: text }).then(function () {
                form.reset();
                setStatus('Note saved.', 'ok');
                return loadNotes();
            }).catch(function (error) {
                setStatus(error.message, 'error');
            }).then(function () {
                if (submit) {
                    submit.disabled = false;
                }
            });
        });
    }

    loadNotes();
})();
