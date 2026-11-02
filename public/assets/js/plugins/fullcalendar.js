document.addEventListener('DOMContentLoaded', function () {

    // Build summary: { 'YYYY-MM-DD': { 'HH:MM': count } }
    var timesByDate = {};
    if (window.scheduledFollowups) {
        window.scheduledFollowups.forEach(function (f) {
            if (f.followup_date) {
                var parts = f.followup_date.split(/[T ]/);
                var date  = parts[0];
                var time  = parts[1] ? parts[1].substring(0, 5) : '00:00';
                if (!timesByDate[date]) timesByDate[date] = {};
                timesByDate[date][time] = (timesByDate[date][time] || 0) + 1;
            }
        });
    }

    // Total count per date (used in week/day views)
    function totalForDate(dateStr) {
        if (!timesByDate[dateStr]) return 0;
        return Object.values(timesByDate[dateStr]).reduce(function (s, n) { return s + n; }, 0);
    }

    // Format "HH:MM" → "10:16a" / "2:05p"
    function formatTime(hhmm) {
        var parts = hhmm.split(':');
        var h = parseInt(parts[0], 10);
        var m = parts[1];
        var ampm = h >= 12 ? 'p' : 'a';
        h = h % 12 || 12;
        return h + ':' + m + ampm;
    }

    var calendarEl = document.getElementById('calendar');
    if (!calendarEl) return;

    var currentView = 'month';
    var currentDate = new Date();

    // ── Helpers ──────────────────────────────────────────────
    function pad(n) { return String(n).padStart(2, '0'); }

    function toDateStr(y, m, d) {
        return y + '-' + pad(m + 1) + '-' + pad(d);
    }

    function getToday() {
        var t = new Date();
        return toDateStr(t.getFullYear(), t.getMonth(), t.getDate());
    }

    function getWeekStart(date) {
        var d = new Date(date);
        d.setDate(d.getDate() - d.getDay());
        return d;
    }

    function addDays(date, n) {
        var d = new Date(date);
        d.setDate(d.getDate() + n);
        return d;
    }

    var MONTH_NAMES = ['January','February','March','April','May','June',
                       'July','August','September','October','November','December'];
    var DAY_SHORT   = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    var DAY_LONG    = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

    function getTitle() {
        if (currentView === 'month') {
            return MONTH_NAMES[currentDate.getMonth()] + ' ' + currentDate.getFullYear();
        }
        if (currentView === 'week') {
            var ws  = getWeekStart(currentDate);
            var we  = addDays(ws, 6);
            var fmt = function (d) { return MONTH_NAMES[d.getMonth()].slice(0, 3) + ' ' + d.getDate(); };
            return fmt(ws) + ' \u2013 ' + fmt(we) + ', ' + ws.getFullYear();
        }
        return DAY_LONG[currentDate.getDay()] + ', ' +
               MONTH_NAMES[currentDate.getMonth()] + ' ' + currentDate.getDate() + ', ' +
               currentDate.getFullYear();
    }

    // ── Navigation ───────────────────────────────────────────
    function navigate(dir) {
        if (currentView === 'month') {
            currentDate = new Date(currentDate.getFullYear(), currentDate.getMonth() + dir, 1);
        } else if (currentView === 'week') {
            currentDate = addDays(currentDate, dir * 7);
        } else {
            currentDate = addDays(currentDate, dir);
        }
        render();
    }

    function goToday() { currentDate = new Date(); render(); }
    function setView(view) { currentView = view; render(); }

    // ── View Renderers ────────────────────────────────────────
    function renderMonthView() {
        var year        = currentDate.getFullYear();
        var month       = currentDate.getMonth();
        var firstDay    = new Date(year, month, 1).getDay();
        var daysInMonth = new Date(year, month + 1, 0).getDate();
        var todayStr    = getToday();

        var html = '<div class="cal-month-grid">';

        html += '<div class="cal-month-header">';
        DAY_SHORT.forEach(function (d) {
            html += '<div class="cal-month-day-name">' + d + '</div>';
        });
        html += '</div>';

        html += '<div class="cal-month-body">';

        for (var i = 0; i < firstDay; i++) {
            html += '<div class="cal-day-cell cal-day-empty"></div>';
        }

        for (var d = 1; d <= daysInMonth; d++) {
            var dateStr = toDateStr(year, month, d);
            var isToday = dateStr === todayStr;
            var times   = timesByDate[dateStr];

            html += '<div class="cal-day-cell' + (isToday ? ' cal-today' : '') + '" data-date="' + dateStr + '">';
            html += '<span class="cal-day-num' + (isToday ? ' cal-today-num' : '') + '">' + d + '</span>';

            if (times) {
                Object.keys(times).sort().forEach(function (hhmm) {
                    var count     = times[hhmm];
                    var timeLabel = formatTime(hhmm);
                    html += '<div class="cal-event-pill" data-date="' + dateStr + '">';
                    html += '<span class="cal-event-dot-circle"></span>';
                    html += '<span class="cal-event-label">' + timeLabel + ' ' + count + ' Followup' + (count > 1 ? 's' : '') + '</span>';
                    html += '</div>';
                });
            }

            html += '</div>';
        }

        html += '</div></div>';
        return html;
    }

    function renderWeekView() {
        var ws       = getWeekStart(currentDate);
        var todayStr = getToday();
        var html     = '<div class="cal-week-grid">';

        for (var i = 0; i < 7; i++) {
            var d       = addDays(ws, i);
            var dateStr = toDateStr(d.getFullYear(), d.getMonth(), d.getDate());
            var isToday = dateStr === todayStr;
            var times   = timesByDate[dateStr];
            var total   = totalForDate(dateStr);

            html += '<div class="cal-week-cell' + (isToday ? ' cal-today' : '') + '" data-date="' + dateStr + '">';
            html += '<div class="cal-week-day-name">' + DAY_SHORT[d.getDay()] + '</div>';
            html += '<div class="cal-week-day-num' + (isToday ? ' cal-today-num' : '') + '">' + d.getDate() + '</div>';

            if (times) {
                Object.keys(times).sort().forEach(function (hhmm) {
                    var count     = times[hhmm];
                    var timeLabel = formatTime(hhmm);
                    html += '<div class="cal-week-event" data-date="' + dateStr + '">' +
                            timeLabel + ' ' + count + ' Followup' + (count > 1 ? 's' : '') + '</div>';
                });
            }

            html += '</div>';
        }

        html += '</div>';
        return html;
    }

    function renderDayView() {
        var dateStr = toDateStr(currentDate.getFullYear(), currentDate.getMonth(), currentDate.getDate());
        var times   = timesByDate[dateStr];

        var html = '<div class="cal-day-view">';
        if (times) {
            Object.keys(times).sort().forEach(function (hhmm) {
                var count     = times[hhmm];
                var timeLabel = formatTime(hhmm);
                html += '<div class="cal-day-event-item" data-date="' + dateStr + '">' +
                        '<span class="cal-event-dot-circle"></span>' +
                        timeLabel + ' &mdash; ' + count + ' Followup' + (count > 1 ? 's' : '') + ' scheduled' +
                        '</div>';
            });
        } else {
            html += '<div class="cal-day-empty-msg">No follow-ups scheduled for this day.</div>';
        }
        html += '</div>';
        return html;
    }

    // ── Main Render ───────────────────────────────────────────
    function render() {
        var bodyContent = '';
        if (currentView === 'month')     bodyContent = renderMonthView();
        else if (currentView === 'week') bodyContent = renderWeekView();
        else                             bodyContent = renderDayView();

        calendarEl.innerHTML =
            '<div class="cal-toolbar">' +
                '<div class="cal-toolbar-left">' +
                    '<button class="cal-btn" id="calPrev">&#8249;</button>' +
                    '<button class="cal-btn" id="calNext">&#8250;</button>' +
                    '<button class="cal-btn cal-btn-today" id="calToday">Today</button>' +
                '</div>' +
                '<div class="cal-toolbar-center">' +
                    '<span class="cal-title">' + getTitle() + '</span>' +
                '</div>' +
                '<div class="cal-toolbar-right">' +
                    '<div class="cal-view-tabs">' +
                        '<button class="cal-tab' + (currentView === 'month' ? ' active' : '') + '" data-view="month">Month</button>' +
                        '<button class="cal-tab' + (currentView === 'week'  ? ' active' : '') + '" data-view="week">Week</button>' +
                        '<button class="cal-tab' + (currentView === 'day'   ? ' active' : '') + '" data-view="day">Day</button>' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div class="cal-body">' + bodyContent + '</div>';

        document.getElementById('calPrev').addEventListener('click', function () { navigate(-1); });
        document.getElementById('calNext').addEventListener('click', function () { navigate(1); });
        document.getElementById('calToday').addEventListener('click', goToday);

        calendarEl.querySelectorAll('.cal-tab').forEach(function (tab) {
            tab.addEventListener('click', function () { setView(tab.getAttribute('data-view')); });
        });

        calendarEl.querySelectorAll('[data-date]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.stopPropagation();
                var date = el.getAttribute('data-date');
                if (date) showFollowupsPopup(date);
            });
        });
    }

    // ── Popup ─────────────────────────────────────────────────
    function showFollowupsPopup(date) {
        var popup       = document.getElementById('followupPopup');
        var title       = document.getElementById('popupTitle');
        var bodyContent = document.getElementById('popupContent');
        var loading     = document.getElementById('popupLoading');

        if (!popup || !title || !bodyContent || !loading) return;

        title.textContent  = 'Followup List: ' + date;
        bodyContent.innerHTML = '';
        loading.style.display = 'block';
        popup.style.display   = 'flex';

        fetch(window.scheduledFollowupDataRoute + '?date=' + date)
            .then(function (response) { return response.json(); })
            .then(function (res) {
                loading.style.display = 'none';
                if (res.success && res.data.length > 0) {
                    var priorityColors = {
                        urgent_high: '#900', very_high: '#c00', high: '#e74c3c',
                        medium: '#d68910', low: '#22ca33', very_low: '#3498db'
                    };
                    var priorityOrder = { urgent_high: 0, very_high: 1, high: 2, medium: 3, low: 4, very_low: 5 };

                    var sorted = res.data.slice().sort(function (a, b) {
                        var ac = a.status === 'completed' ? 1 : 0;
                        var bc = b.status === 'completed' ? 1 : 0;
                        if (ac !== bc) return ac - bc;
                        return (priorityOrder[a.priority] !== undefined ? priorityOrder[a.priority] : 6) -
                               (priorityOrder[b.priority] !== undefined ? priorityOrder[b.priority] : 6);
                    });

                    sorted.forEach(function (f) {
                        var lead       = f.lead;
                        var contact    = lead ? lead.contact : null;
                        var pipelineId = lead ? (lead.pipeline_id || 1) : 1;
                        var leadId     = lead ? lead.id : 1;
                        var url        = '/pipelines?pipeline_id=' + pipelineId + '&lead_id=' + leadId;

                        var contactName = contact ? (contact.name || 'Unknown Contact') : 'Unknown Contact';
                        var companyName = (contact && contact.companies && contact.companies.length > 0)
                            ? ', <span style="font-weight:400;opacity:0.8;">' + contact.companies[0].name + '</span>'
                            : '';

                        var isCompleted   = f.status === 'completed';
                        var priorityColor = priorityColors[f.priority] || '#f5a623';
                        var priorityLabel = f.priority ? f.priority.replace(/_/g, ' ') : '';
                        var leadTitle     = f.title || (lead ? lead.title : 'No Title') || 'No Title';
                        var leadDesc      = f.description || 'No description provided.';
                        var leadValue     = lead ? (lead.value || 0) : 0;

                        bodyContent.innerHTML +=
                            '<a href="' + url + '" class="lead-mini-card' + (isCompleted ? ' lmc-completed' : '') + '">' +
                                '<div class="lmc-priority-ribbon" style="background-color:' + (isCompleted ? '#10b981' : priorityColor) + ';"></div>' +
                                '<div class="d-flex justify-content-between align-items-center">' +
                                    '<div class="lmc-contact m-0" style="' + (isCompleted ? 'text-decoration:line-through;opacity:0.6;' : '') + '">' + contactName + companyName + '</div>' +
                                    (isCompleted
                                        ? '<span style="font-size:0.68rem;font-weight:700;color:#10b981;">&#10003; completed</span>'
                                        : '<span class="lmc-tasks" style="color:' + priorityColor + ';">' + priorityLabel + '</span>') +
                                '</div>' +
                                '<div class="lmc-followup-title" style="' + (isCompleted ? 'opacity:0.5;text-decoration:line-through;' : '') + '">' + leadTitle + '</div>' +
                                '<div class="lmc-description" style="' + (isCompleted ? 'opacity:0.5;' : '') + '">' + leadDesc + '</div>' +
                                '<div class="lmc-footer">' +
                                    '<span class="lmc-value" style="' + (isCompleted ? 'opacity:0.5;' : '') + '">\u20B9' + leadValue + '</span>' +
                                '</div>' +
                            '</a>';
                    });
                } else {
                    bodyContent.innerHTML = '<p class="text-center text-muted p-3">No followups scheduled for this day.</p>';
                }
            })
            .catch(function (err) {
                console.error('AJAX Error:', err);
                loading.style.display = 'none';
                bodyContent.innerHTML = '<p class="text-center text-danger p-3">Error fetching data.</p>';
            });
    }

    render();

    // ── Popup Drag / Minimize / Close ─────────────────────────
    var popup    = document.getElementById('followupPopup');
    var header   = document.getElementById('popupHeader');
    var btnClose = document.getElementById('btnClosePopup');
    var btnMin   = document.getElementById('btnMinimizePopup');

    if (popup && header) {
        var isDragging = false;
        var offset     = { x: 0, y: 0 };

        header.addEventListener('mousedown', function (e) {
            isDragging = true;
            offset.x   = e.clientX - popup.offsetLeft;
            offset.y   = e.clientY - popup.offsetTop;
        });
        document.addEventListener('mousemove', function (e) {
            if (!isDragging) return;
            popup.style.left  = (e.clientX - offset.x) + 'px';
            popup.style.top   = (e.clientY - offset.y) + 'px';
            popup.style.right = 'auto';
        });
        document.addEventListener('mouseup', function () { isDragging = false; });

        if (btnClose) {
            btnClose.addEventListener('click', function () { popup.style.display = 'none'; });
        }
        if (btnMin) {
            btnMin.addEventListener('click', function () {
                popup.classList.toggle('popup-minimized');
                var icon = btnMin.querySelector('i');
                if (icon) {
                    icon.className = popup.classList.contains('popup-minimized')
                        ? 'fi fi-rr-expand-arrows'
                        : 'fi fi-rr-minus-small';
                }
            });
        }
    }

});
