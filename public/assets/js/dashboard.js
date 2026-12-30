const POLL_MS = 3000;
const FIX_STALE_MS = 10000;
const START_POSITION = [28.2096, 83.9856];
const STATUS_TEXT = {
    moving: "Online",
    stopped: "Stopped",
    paused: "Paused",
    waiting: "Waiting for GPS",
    offline: "Offline"
};

const el = (id) => document.getElementById(id);
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

let ride = null;
let me = null;
let map = null;
let trail = null;
let fix = null;
let watchId = null;
let wakeLock = null;
let rideStartedAt = 0;
let hasCentred = false;
let requestNumber = 0;
let shownNumber = 0;
let actionPending = false;
let noticeTimer = null;
const markers = new Map();
const activeSos = new Set();

function notify(message, isError = false) {
    const notice = el("notice");
    notice.textContent = message;
    notice.classList.toggle("error", isError);
    notice.hidden = false;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => { notice.hidden = true; }, 6000);
}

async function request(action, body) {
    const number = ++requestNumber;
    const options = body === undefined ? {} : {
        method: "POST",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken },
        body: JSON.stringify(body)
    };
    let response;
    let data;
    try {
        response = await fetch(`api.php?action=${action}`, {
            ...options,
            signal: AbortSignal.timeout(10000)
        });
        data = await response.json();
    } catch {
        throw new Error("Connection lost. Retrying...");
    }
    if (response.status === 401) {
        location.href = "index.php";
    }
    if (!response.ok) {
        throw new Error(data.error);
    }
    if (number > shownNumber) {
        shownNumber = number;
        render(data);
    }
}

async function act(action, body = {}) {
    if (actionPending) {
        return false;
    }
    actionPending = true;
    try {
        await request(action, body);
        return true;
    } catch (error) {
        notify(error.message, true);
        return false;
    } finally {
        actionPending = false;
    }
}

async function poll() {
    try {
        if (!actionPending) {
            if (ride && fix && me.status !== "paused") {
                await request("location", {
                    lat: fix.lat,
                    lng: fix.lng,
                    accuracy: fix.accuracy,
                    speed: Date.now() - fix.time < FIX_STALE_MS ? fix.speed : 0
                });
            } else {
                await request("state");
            }
        }
    } catch (error) {
        if (ride) {
            await request("state").catch(() => notify(error.message, true));
        } else {
            notify(error.message, true);
        }
    }
    setTimeout(poll, POLL_MS);
}

function render(state) {
    const previousRide = ride;
    const previousMe = me;
    ride = state.ride;
    me = state.members.find((member) => member.isMe) ?? null;

    if (previousRide && previousRide.code !== ride?.code) {
        closeRide();
        notify(`Ride finished. You rode ${previousMe.distance.toFixed(1)} km.`);
    }
    el("lobby").hidden = Boolean(ride);
    el("rideView").hidden = !ride;
    if (!ride) {
        return;
    }
    if (!map) {
        openRide();
    }

    rideStartedAt = Date.now() - ride.elapsed * 1000;
    el("rideTitle").textContent = ride.name;
    el("codeText").textContent = ride.code;
    el("riderCount").textContent = state.members.length;
    el("onlineCount").textContent =
        state.members.filter((member) => ["moving", "stopped"].includes(member.status)).length;
    el("distance").textContent = `${me.distance.toFixed(1)} km`;
    el("mySpeed").textContent = `${Math.round(me.speed)} km/h`;
    el("myMaxSpeed").textContent = `${Math.round(me.maxSpeed)} km/h`;
    el("myStatus").textContent = STATUS_TEXT[me.status];
    el("myStatus").dataset.status = me.status;

    const paused = me.status === "paused";
    el("pauseButton").querySelector("span").textContent = paused ? "Resume Ride" : "Pause Ride";
    el("pauseButton").querySelector("i").className = paused ? "fa-solid fa-play" : "fa-solid fa-pause";
    el("leaveButton").querySelector("span").textContent = ride.isLeader ? "End Ride" : "Leave Ride";
    el("sosButton").querySelector("span").textContent = me.sos ? "I'm Safe" : "SOS Emergency";

    renderDuration();
    renderMembers(state.members);
    renderMarkers(state.members);
    renderSos(state.members);
}

function renderDuration() {
    if (!ride) {
        return;
    }
    const total = Math.max(0, Math.floor((Date.now() - rideStartedAt) / 1000));
    el("duration").textContent = [total / 3600, (total / 60) % 60, total % 60]
        .map((part) => String(Math.floor(part)).padStart(2, "0"))
        .join(":");
}

function element(tag, className, text = "") {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    return node;
}

function displayName(member) {
    return (member.isMe ? "You" : member.name) + (member.isLeader ? " (Leader)" : "");
}

function renderMembers(members) {
    el("members").replaceChildren(...members.map((member) => {
        const row = element("button", "member");
        row.type = "button";
        row.dataset.status = member.status;
        row.classList.toggle("sos", member.sos);
        const information = element("div", "member-information");
        const avatar = element("div", "member-avatar");
        avatar.append(element("i", "fa-regular fa-user"));
        const text = element("div", "member-text");
        text.append(
            element("strong", "", displayName(member)),
            element("small", "", member.sos ? "SOS" : STATUS_TEXT[member.status])
        );
        information.append(avatar, element("span", "status-dot"), text);
        row.append(information, element("span", "member-speed", `${Math.round(member.speed)} km/h`));
        row.addEventListener("click", () => showOnMap(member));
        return row;
    }));
}

function showOnMap(member) {
    if (member.lat === null) {
        notify(`${displayName(member)}: no location to show yet.`);
        return;
    }
    map.setView([member.lat, member.lng], 16);
}

function renderMarkers(members) {
    const located = members.filter((member) => member.lat !== null);
    const ids = new Set(located.map((member) => member.id));
    for (const [id, marker] of markers) {
        if (!ids.has(id)) {
            marker.remove();
            markers.delete(id);
        }
    }
    for (const member of located) {
        const label = element("div", "map-member-label");
        label.dataset.status = member.status;
        label.classList.toggle("me", member.isMe);
        label.classList.toggle("sos", member.sos);
        const detail = member.sos ? "SOS"
            : member.status === "moving" ? `${Math.round(member.speed)} km/h`
            : STATUS_TEXT[member.status];
        label.append(element("strong", "", displayName(member)), element("span", "", detail));
        const icon = L.divIcon({ className: "", html: label, iconSize: [0, 0] });
        if (markers.has(member.id)) {
            markers.get(member.id).setLatLng([member.lat, member.lng]).setIcon(icon);
        } else {
            markers.set(member.id, L.marker([member.lat, member.lng], { icon }).addTo(map));
        }
    }
    if (!hasCentred && located.length) {
        hasCentred = true;
        map.fitBounds(located.map((member) => [member.lat, member.lng]), { maxZoom: 15, padding: [60, 60] });
    }
}

function renderSos(members) {
    const inTrouble = members.filter((member) => member.sos);
    const banner = el("sosBanner");
    banner.hidden = inTrouble.length === 0;
    const text = inTrouble
        .map((member) => member.isMe ? "Your SOS is showing to everyone in this ride" : `SOS: ${member.name} needs help`)
        .join(" · ");
    if (banner.textContent !== text) {
        banner.textContent = text;
    }
    for (const member of inTrouble) {
        if (!activeSos.has(member.id) && !member.isMe) {
            navigator.vibrate?.([400, 200, 400, 200, 400]);
            if (member.lat !== null) {
                map.setView([member.lat, member.lng], 16);
            }
        }
    }
    activeSos.clear();
    inTrouble.forEach((member) => activeSos.add(member.id));
}

function openRide() {
    map = L.map("map").setView(START_POSITION, 13);
    L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);
    trail = L.polyline([], { color: "#0868ed", weight: 4, opacity: 0.95 }).addTo(map);
    startGps();
    keepScreenOn();
}

function closeRide() {
    stopGps();
    wakeLock?.release();
    wakeLock = null;
    map.remove();
    map = null;
    markers.clear();
    activeSos.clear();
    hasCentred = false;
}

function startGps() {
    if (!navigator.geolocation || !window.isSecureContext) {
        el("gpsStatus").textContent = "GPS needs an HTTPS link";
        return;
    }
    el("gpsStatus").textContent = "Finding your location...";
    watchId = navigator.geolocation.watchPosition(onPosition, (error) => {
        el("gpsStatus").textContent = error.code === error.PERMISSION_DENIED
            ? "Location blocked. Allow it in your browser settings."
            : "Searching for GPS signal...";
    }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
}

function stopGps() {
    if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
    }
    watchId = null;
    fix = null;
}

function onPosition({ coords }) {
    const next = { lat: coords.latitude, lng: coords.longitude, accuracy: coords.accuracy, time: Date.now(), speed: 0 };
    if (coords.speed !== null && !Number.isNaN(coords.speed)) {
        next.speed = coords.speed * 3.6;
    } else if (fix && next.accuracy <= 30 && next.time > fix.time) {
        const metres = map.distance([fix.lat, fix.lng], [next.lat, next.lng]);
        next.speed = metres > 3 ? (metres / (next.time - fix.time)) * 3600 : 0;
    }
    next.speed = Math.min(Math.max(next.speed, 0), 400);
    fix = next;
    el("gpsStatus").textContent = `GPS on, accurate to ${Math.round(fix.accuracy)} m`;
    if (fix.accuracy <= 100) {
        trail.addLatLng([fix.lat, fix.lng]);
    }
}

async function keepScreenOn() {
    try {
        wakeLock = await navigator.wakeLock?.request("screen");
    } catch {
        wakeLock = null;
    }
}

async function copy(text, message) {
    try {
        await navigator.clipboard.writeText(text);
        notify(message);
    } catch {
        notify(text);
    }
}

el("createForm").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (await act("create", { name: el("rideName").value })) {
        event.target.reset();
    }
});

el("joinForm").addEventListener("submit", async (event) => {
    event.preventDefault();
    if (await act("join", { code: el("rideCode").value })) {
        event.target.reset();
    }
});

el("copyCode").addEventListener("click", () => copy(ride.code, "Ride code copied."));

el("pauseButton").addEventListener("click", async () => {
    const pausing = me.status !== "paused";
    if (await act("pause", { active: pausing }) && ride) {
        if (pausing) {
            stopGps();
            el("gpsStatus").textContent = "Paused. Your location is not shared.";
        } else {
            trail.setLatLngs([]);
            startGps();
        }
    }
});

el("leaveButton").addEventListener("click", () => {
    if (confirm(ride.isLeader ? "End this ride for everyone?" : "Leave this ride?")) {
        act("leave");
    }
});

el("shareButton").addEventListener("click", async () => {
    if (!fix) {
        notify("Your location is not available yet.", true);
        return;
    }
    const url = `https://www.google.com/maps?q=${fix.lat},${fix.lng}`;
    if (navigator.share) {
        await navigator.share({ title: "Hello Riders", text: "Here is my current location.", url }).catch(() => {});
    } else {
        copy(url, "Location link copied.");
    }
});

el("sosButton").addEventListener("click", async () => {
    const sending = !me.sos;
    const wasPaused = me.status === "paused";
    if (sending && !confirm("Alert everyone in this ride? This does not call emergency services.")) {
        return;
    }
    if (await act("sos", { active: sending }) && sending && wasPaused && ride) {
        trail.setLatLngs([]);
        startGps();
    }
});

document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible" && ride) {
        keepScreenOn();
    }
});

setInterval(renderDuration, 1000);
poll();
