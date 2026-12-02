const COMPANY_LOCATION = {
    latitude: 6.149338162027305,
    longitude: 100.3695158379911,
    label: 'Office Pin'
};

const MAX_RADIUS_M = 300;

function toRadians(degrees) {
    return degrees * (Math.PI / 180);
}

function getDistanceInKm(lat1, lon1, lat2, lon2) {
    const earthRadiusKm = 6371;
    const dLat = toRadians(lat2 - lat1);
    const dLon = toRadians(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRadians(lat1)) * Math.cos(toRadians(lat2)) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return earthRadiusKm * c;
}

function showMessage(text, type) {
    const messageBox = document.getElementById('locationMessage');
    messageBox.textContent = text;
    messageBox.className = 'message ' + type;
}

function updateLocationText(latitude, longitude, accuracy) {
    const locationValue = document.getElementById('locationValue');
    locationValue.textContent = 'Current Location: ' + latitude.toFixed(6) + ', ' + longitude.toFixed(6) + ' (±' + Math.round(accuracy) + 'm)';
}

function sendClockAction(action, latitude, longitude) {
    const formData = new URLSearchParams();
    formData.append('action', action);
    formData.append('latitude', latitude);
    formData.append('longitude', longitude);
    formData.append('csrf_token', window.KMC_CSRF_TOKEN || '');

    console.log('[Attendance] Sending clock action:', {
        action: action,
        latitude: latitude,
        longitude: longitude,
        csrf_token: window.KMC_CSRF_TOKEN ? 'present' : 'missing',
        endpoint: 'attendance_action.php'
    });

    return fetch('attendance_action.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: formData.toString()
    }).then(function(response) {
        console.log('[Attendance] Response status:', response.status, response.statusText);
        console.log('[Attendance] Content-Type:', response.headers.get('content-type'));
        return response.text().then(function(text) {
            console.log('[Attendance] Raw response body:', text);
            var data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                console.error('[Attendance] Failed to parse JSON response:', text, e);
                throw new Error('Server returned non-JSON (HTTP ' + response.status + '): ' + text);
            }
            if (!response.ok) {
                console.error('[Attendance] Server error response:', data);
                throw new Error(data.message || 'Server error (HTTP ' + response.status + ')');
            }
            return data;
        });
    });
}

function handleClockAction(action) {
    if (!navigator.geolocation) {
        showMessage('Geolocation is not supported by this browser.', 'error');
        return;
    }

    navigator.geolocation.getCurrentPosition(
        function(position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            const accuracy = position.coords.accuracy || 0;
            updateLocationText(latitude, longitude, accuracy);

            const distance = getDistanceInKm(
                latitude,
                longitude,
                COMPANY_LOCATION.latitude,
                COMPANY_LOCATION.longitude
            ) * 1000;

            if (distance > MAX_RADIUS_M) {
                showMessage(
                    'You are ' + Math.round(distance) + ' meters away from the pinned office location. You cannot clock ' + action + ' outside the ' + MAX_RADIUS_M + ' meter radius.',
                    'error'
                );
                return;
            }

            sendClockAction(action, latitude, longitude).then(function(result) {
                if (result.success) {
                    showMessage(
                        'Clock ' + action + ' successful and saved. You are within the ' + MAX_RADIUS_M + ' meter radius of the pinned office location.',
                        'success'
                    );
                    setTimeout(function() {
                        window.location.reload();
                    }, 900);
                } else {
                    showMessage(result.message || 'Something went wrong. Please try again.', 'error');
                }
            }).catch(function(err) {
                console.error('[Attendance] Clock action failed:', err);
                showMessage(err.message || 'Could not reach the server. Please try again.', 'error');
            });
        },
        function() {
            showMessage('Location access denied. Please allow location access to clock in or out.', 'error');
        },
        {
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 0
        }
    );
}

document.querySelector('.clock-in').addEventListener('click', function() {
    handleClockAction('in');
});

document.querySelector('.clock-out').addEventListener('click', function() {
    handleClockAction('out');
});

function updateTime() {
    const timeElement = document.getElementById('currentTime');
    if (timeElement) {
        const now = new Date();
        const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        const day = now.getDate() < 10 ? '0' + now.getDate() : now.getDate();
        const month = months[now.getMonth()];
        const year = now.getFullYear();

        let hours = now.getHours();
        let minutes = now.getMinutes();
        let seconds = now.getSeconds();
        const ampm = hours >= 12 ? 'PM' : 'AM';

        hours = hours % 12;
        hours = hours ? hours : 12;
        const hoursStr = hours < 10 ? '0' + hours : hours;
        const minutesStr = minutes < 10 ? '0' + minutes : minutes;
        const secondsStr = seconds < 10 ? '0' + seconds : seconds;

        timeElement.textContent = `${day} ${month} ${year}, ${hoursStr}:${minutesStr}:${secondsStr} ${ampm}`;
    }
}

updateTime();
setInterval(updateTime, 1000);

function initLocation() {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            function(position) {
                updateLocationText(position.coords.latitude, position.coords.longitude, position.coords.accuracy || 0);
            },
            function() {
                document.getElementById('locationValue').textContent = 'Current Location: Location access denied';
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
        );
    } else {
        document.getElementById('locationValue').textContent = 'Current Location: Geolocation not supported';
    }
}

initLocation();