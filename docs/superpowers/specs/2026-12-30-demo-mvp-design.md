# Hello Riders demo MVP: design

**Why:** show a supervisor two phones, opened through ngrok, seeing each other move on a live map.

**Goals**
- Sign up, log in, log out; the dashboard requires login.
- Create a ride and get a join code; others join with it.
- Live map with real riders, speed, distance, duration and online/stopped/paused status.
- Pause stops sharing location. SOS alerts every rider in the ride. The leader ends the ride for all; others leave.

**Non-goals:** SMS alerts, password reset, tracking while the phone is locked, ride history, profile, settings, ETA.

**Approaches**
- Picked: plain PHP, MySQL and the existing screens, polling every 3 seconds. Smallest change, runs locally.
- Rejected: WebSockets (an extra server process) and Laravel (a rewrite). Neither improves the demo.

**Decisions**
- Only `public/` is served, so ngrok cannot expose `.git` or database settings.
- `users` replaces `userLoginInfo`; passwords are hashed; queries are prepared; POST requests carry a CSRF token.
- "Hello Riders" is the only product name in text; logo images are unchanged.
- The old root PHP/JS/CSS files and `location/` are deleted.
- The README covers setup, ngrok and the demo steps.

**Acceptance:** an automated check with two simulated riders passes; the owner runs the final two-phone test.
