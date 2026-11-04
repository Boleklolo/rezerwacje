document.addEventListener('DOMContentLoaded', function () {
    const calendarEl = document.getElementById('admin-calendar');
    if (!calendarEl || typeof FullCalendar === 'undefined') {
        return;
    }

    const employeeSelect = document.getElementById('calendar-employee');
    const details = document.getElementById('calendar-details');

    function addLine(label, value) {
        const p = document.createElement('p');
        const b = document.createElement('strong');
        b.textContent = label + ': ';
        p.append(b, value);
        details.appendChild(p);
    }

    // textContent zamiast innerHTML, zeby dane z bazy nie wykonaly sie jako HTML (XSS z cygana waow)
    function showDetails(event) {
        const props = event.extendedProps;
        details.replaceChildren();

        const title = document.createElement('h2');
        title.textContent = event.title;
        details.appendChild(title);

        Object.entries(props.details).forEach(function ([label, value]) {
            addLine(label, value);
        });

        const link = document.createElement('a');
        link.className = 'btn';
        link.href = props.link;
        link.textContent = props.linkLabel;
        details.appendChild(link); // Dolaczenie dziecka do rodziny ktora go nie chce xdlol

        details.hidden = false;
    }

    const calendar = new FullCalendar.Calendar(calendarEl, {
        locale: 'pl',
        firstDay: 1,
        initialView: window.innerWidth < 700 ? 'timeGridDay' : 'dayGridMonth',
        height: 'auto',
        nowIndicator: true,
        slotMinTime: '07:00:00',
        slotMaxTime: '19:00:00',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },
        events: function (info, success, failure) {
            const params = new URLSearchParams({
                start: info.startStr,
                end: info.endStr,
                employee_id: employeeSelect.value
            });
            fetch(calendarEl.dataset.eventsUrl + '?' + params)
                .then(function (response) {
                    if (!response.ok) { 
                        throw new Error('Błąd pobierania wydarzeń');
                    }
                    return response.json();
                })
                .then(success)
                .catch(failure); // Chce isc spac juz
        },
        eventClick: function (info) {
            info.jsEvent.preventDefault();
            showDetails(info.event);
        }
    });

    employeeSelect.addEventListener('change', function () {
        details.hidden = true;
        calendar.refetchEvents();
    });

    calendar.render();
});