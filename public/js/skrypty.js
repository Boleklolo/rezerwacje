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

document.addEventListener('DOMContentLoaded', function () {
    const serviceSelect = document.getElementById('reservation-service');
    const employeeSelect = document.getElementById('reservation-employee');
    const dateInput = document.querySelector('input[name="reservation_date"]');
    const slots = document.getElementById('reservation-slots');
    if (!serviceSelect || !employeeSelect || !slots) {
        return;
    }

    let employeeRequest;

    function clearAvailableSlots() {
        slots.replaceChildren();
    }

    function resetEmployees(message, disabled) {
        employeeSelect.replaceChildren(new Option(message, ''));
        employeeSelect.value = '';
        employeeSelect.disabled = disabled;
    }

    serviceSelect.addEventListener('change', function () {
        clearAvailableSlots();
        if (employeeRequest) {
            employeeRequest.abort();
        }
        const serviceId = serviceSelect.value;
        if (!serviceId) {
            resetEmployees('Najpierw wybierz usługę', true);
            return;
        }

        employeeSelect.disabled = true;
        resetEmployees('Pobieranie pracowników…', true);
        const url = new URL(serviceSelect.dataset.employeesUrl, window.location.origin);
        url.searchParams.set('service_id', serviceId);
        employeeRequest = new AbortController();

        fetch(url, { signal: employeeRequest.signal })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Nie udało się pobrać listy pracowników.');
                }
                return response.json();
            })
            .then(function (employees) {
                if (serviceSelect.value !== serviceId) {
                    return;
                }
                const options = [new Option('-- Wybierz pracownika --', '')];
                employees.forEach(function (employee) {
                    options.push(new Option(employee.name + ' ' + employee.surname, employee.id));
                });
                employeeSelect.replaceChildren(...options);
                employeeSelect.disabled = employees.length === 0;
                if (employees.length === 0) {
                    resetEmployees('Brak pracowników dla tej usługi', true);
                }
            })
            .catch(function (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                resetEmployees('Nie udało się pobrać pracowników', true);
                console.error(error);
            });
    });

    const showButton = document.getElementById('reservation-show');
    if (showButton) {
        showButton.style.display = 'none'; // z JS terminy ladują sie same
    }

    let slotsRequest;

    // HTML przychodzi z naszego serwera i jest tam escapowany, wiec innerHTML jest ok
    function loadSlots() {
        clearAvailableSlots();
        if (slotsRequest) {
            slotsRequest.abort();
        }
        if (!serviceSelect.value || !employeeSelect.value || !dateInput || !dateInput.value) {
            return;
        }

        const url = new URL((window.APP_BASE_PATH || '') + '/rezerwacja/terminy', window.location.origin);
        url.searchParams.set('service_id', serviceSelect.value);
        url.searchParams.set('employee_id', employeeSelect.value);
        url.searchParams.set('reservation_date', dateInput.value);
        slots.textContent = 'Szukanie wolnych terminów…';
        slotsRequest = new AbortController();

        fetch(url, { signal: slotsRequest.signal })
            .then(function (response) {
                if (response.redirected) {
                    window.location.href = response.url; // sesja wygasla
                    return null;
                }
                if (!response.ok) {
                    throw new Error('Nie udało się pobrać terminów.');
                }
                return response.text();
            })
            .then(function (html) {
                if (html !== null) {
                    slots.innerHTML = html;
                }
            })
            .catch(function (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                slots.textContent = 'Nie udało się pobrać terminów. Spróbuj ponownie.';
                console.error(error);
            });
    }

    employeeSelect.addEventListener('change', loadSlots);
    if (dateInput) {
        dateInput.addEventListener('change', loadSlots);
    }
    if (!serviceSelect.value) {
        resetEmployees('Najpierw wybierz usługę', true);
    }
});
