# Performance runs on the local staging (17 Nov 2026)

These are **preliminary results**. Treat them as a check that the portal works under load, not as evidence of production capacity:
- **Same laptop:** JMeter and the portal ran on one laptop, so they competed for the same CPU.
- **Targets:** the Table 5.2 values, decided by the researcher on 17 Nov 2026 (see ../../decisions-2026-11-17.md).
- **Not the agreed server:** the agreed test or production server must be measured again.

**Setup**

| | |
|---|---|
| Target | `https://localhost:8443`: Apache 2.4.58 (XAMPP binary, own config) with PHP 8.4.27 (mod_php, OPcache), MariaDB 11.4.13; production settings (`APP_ENV=production`, debug off, config/route/view caches); restricted runtime database account; queue worker sending e-mail to a local SMTP catcher |
| Data | Separate database `mpp_usim_portal_perf`, `PerformanceSeeder`: 100 synthetic students, 3 admins, 1 owner, 30 announcements |
| Machine | Intel Core i5-8365U (4 cores / 8 threads, 1.6 GHz), 15.8 GB RAM, Windows 11. JMeter 5.6.3 ran on the same machine |
| Load | 50 concurrent users per run, 60 s ramp-up, 300 s at full load. One scenario per run. P1/P2 wait 1–3 s between requests, P3 4–6 s |
| Code | Branch `release/prep-2026-11-17`; runs made between commits `1cc903f` and the release commit |
| Targets (decided 17 Nov 2026) | 95th percentile under 3000 ms, errors under 1 % |

## Results (all measured requests together; times in ms)

| Run | Scenario | Samples | Errors % | Median | P90 | P95 | P99 | Req/s | Targets |
|---|---|---|---|---|---|---|---|---|---|
| 1 | P1 login | 5,879 | 0.00 | 347 | 588 | 739 | 1,326 | 19.76 | met |
| 2 | P1 login | 5,594 | 0.00 | 426 | 852 | 1,064 | 1,616 | 18.78 | met |
| 3 | P1 login | 5,875 | 0.00 | 332 | 638 | 740 | 986 | 19.75 | met |
| 1 | P2 feed | 6,458 | 0.00 | 41 | 54 | 64 | 134 | 22.08 | met |
| 2 | P2 feed | 6,502 | 0.00 | 40 | 58 | 66 | 108 | 22.14 | met |
| 3 | P2 feed | 6,538 | 0.00 | 34 | 52 | 55 | 85 | 22.24 | met |
| 1 | P3 proposal | 2,517 | **1.99** | 94 | 172 | 196 | 273 | 8.90 | **not met** (errors) |
| 2 | P3 proposal | 2,534 | 0.99 | 92 | 156 | 179 | 236 | 8.86 | met (barely) |
| 3 | P3 proposal | 2,519 | 0.64 | 105 | 182 | 226 | 383 | 8.91 | met |
| 1′ | P3 proposal, rerun after the fix | 2,523 | 0.00 | 103 | 158 | 175 | 231 | 8.88 | met |
| 2′ | P3 proposal, rerun after the fix | 2,520 | 0.00 | 96 | 158 | 172 | 223 | 8.87 | met |
| 3′ | P3 proposal, rerun after the fix | 2,518 | 0.00 | 100 | 158 | 172 | 221 | 8.81 | met |

The slowest request is `POST /login`, with a P95 of 839–1,264 ms across the 3 runs. That's expected: password checking (bcrypt, cost 12) is deliberately slow, and 50 users signed in repeatedly on a 4-core laptop.

## Investigation of the P3 errors (runs 1–3)

The raw results (`results.jtl`) show two causes. Neither is a portal defect.

1. **`NoHttpResponseException: localhost:8443 failed to respond`.**
   - Apache closes idle keep-alive connections after 5 s (its default `KeepAliveTimeout`), and P3 waits 4–6 s between requests.
   - JMeter sometimes reused a connection Apache had just closed. A browser retries in that case; JMeter records an error.
   - The next form submission then had no CSRF token and got 419.
   - P1 and P2 wait only 1–3 s, so they never hit this.
2. **One virtual user never signed in** (run 1, 24 + 24 failures).
   - Its one-off sign-in hit the same closed connection.
   - Every later request by that user landed on the sign-in page, because the test plan does not sign in again.

**Fix (test harness only):** `run.ps1` now sets `httpclient4.validate_after_inactivity=1000` and `httpclient4.idletimeout=4000`, so JMeter, like a browser, never reuses a connection the server has closed. The portal and Apache were not changed. The three P3 reruns (1′–3′) had **0 errors**.

P1 and P2 were not rerun: they had no errors, and the fix only affects connections idle for more than about 4 s.

## Files

- **Per run:** `summary.md`, `results.jtl` (raw samples) and `run.properties` (no password).
- **HTML reports:** rebuild a report from a run's raw results with:

  ```bash
  jmeter -g results.jtl -o report
  ```
