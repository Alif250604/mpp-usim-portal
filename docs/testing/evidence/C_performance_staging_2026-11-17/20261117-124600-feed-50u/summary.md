# Performance run: feed

- Date: 2026-11-17 12:51 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P2 GET /announcements | 3264 | 0.0 | 46 | 43 | 60 | 69 | 107 | 11.11 |
| Total | 6502 | 0.0 | 43 | 40 | 58 | 66 | 108 | 22.14 |
| P2 GET /announcements/{id} | 3238 | 0.0 | 41 | 38 | 54 | 63 | 108 | 11.11 |

Full HTML report: report/index.html
