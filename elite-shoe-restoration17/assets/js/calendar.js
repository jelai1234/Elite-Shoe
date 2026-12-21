// Booking Calendar - fetches day availability from the server
(function() {
    var container = document.getElementById('calendarContainer');
    if (!container) return;

    var hiddenInput = document.getElementById('appointmentDate');
    var selectedDate = hiddenInput.value || '';
    var today = new Date();
    today.setHours(0, 0, 0, 0);
    var viewMonth = today.getMonth();
    var viewYear = today.getFullYear();

    var DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    var MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'];

    var dayStatus = {};

    function loadDayStatus(year, month) {
        var firstDay = new Date(year, month, 1);
        var lastDay = new Date(year, month + 1, 0);
        var startStr = firstDay.toISOString().slice(0, 10);
        var endStr = lastDay.toISOString().slice(0, 10);

        // Fetch bookings count and calendar overrides via AJAX
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'includes/calendar_data.php?start=' + startStr + '&end=' + endStr, true);
        xhr.onreadystatechange = function() {
            if (xhr.readyState === 4 && xhr.status === 200) {
                try {
                    dayStatus = JSON.parse(xhr.responseText);
                } catch (e) {
                    dayStatus = {};
                }
                render();
            }
        };
        xhr.send();
    }

    function dateStr(d) {
        var m = String(viewMonth + 1).padStart(2, '0');
        var dd = String(d).padStart(2, '0');
        return viewYear + '-' + m + '-' + dd;
    }

    function isPast(d) {
        var date = new Date(viewYear, viewMonth, d);
        date.setHours(0, 0, 0, 0);
        return date < today;
    }

    function render() {
        var firstDayOfWeek = new Date(viewYear, viewMonth, 1).getDay();
        var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();

        var html = '<div class="calendar">';
        html += '<div class="calendar-header">';
        html += '<button type="button" class="calendar-nav-btn" onclick="window.__calPrev()">&#8249;</button>';
        html += '<span class="calendar-month">' + MONTH_NAMES[viewMonth] + ' ' + viewYear + '</span>';
        html += '<button type="button" class="calendar-nav-btn" onclick="window.__calNext()">&#8250;</button>';
        html += '</div>';
        html += '<div class="calendar-grid">';
        DAY_NAMES.forEach(function(n) {
            html += '<div class="calendar-day-name">' + n + '</div>';
        });
        for (var i = 0; i < firstDayOfWeek; i++) {
            html += '<div class="calendar-day empty"></div>';
        }
        for (var d = 1; d <= daysInMonth; d++) {
            var ds = dateStr(d);
            var past = isPast(d);
            var st = dayStatus[ds];
            var closed = st && st.closed;
            var full = st && st.full;
            var disabled = past || closed || full;
            var isSelected = selectedDate === ds;
            var isToday = d === today.getDate() && viewMonth === today.getMonth() && viewYear === today.getFullYear();
            var classes = 'calendar-day';
            if (disabled) classes += ' disabled';
            if (isSelected) classes += ' selected';
            if (isToday) classes += ' today';
            if (full) classes += ' full';
            if (closed) classes += ' closed';
            var title = '';
            if (past) title = 'Past date';
            else if (closed) title = (st && st.note) ? st.note : 'Shop closed';
            else if (full) title = 'Fully booked';
            html += '<button type="button" class="' + classes + '" title="' + title + '" ' + (disabled ? 'disabled' : 'onclick="window.__calSelect(\'' + ds + '\')"') + '>' + d + '</button>';
        }
        html += '</div>';
        html += '<div class="calendar-legend">';
        html += '<span><span class="legend-dot selected"></span> Selected</span>';
        html += '<span><span class="legend-dot full"></span> Fully booked</span>';
        html += '<span><span class="legend-dot closed"></span> Closed</span>';
        html += '</div>';
        html += '</div>';
        container.innerHTML = html;
    }

    window.__calSelect = function(ds) {
        selectedDate = ds;
        hiddenInput.value = ds;
        render();
    };

    window.__calPrev = function() {
        viewMonth--;
        if (viewMonth < 0) { viewMonth = 11; viewYear--; }
        loadDayStatus(viewYear, viewMonth);
    };

    window.__calNext = function() {
        viewMonth++;
        if (viewMonth > 11) { viewMonth = 0; viewYear++; }
        loadDayStatus(viewYear, viewMonth);
    };

    loadDayStatus(viewYear, viewMonth);
})();
