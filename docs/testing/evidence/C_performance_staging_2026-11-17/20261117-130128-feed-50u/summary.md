# Performance run: feed

- Date: 2026-11-17 13:06 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P2 GET /announcements | 3280 | 0.0 | 40 | 36 | 54 | 57 | 89 | 11.16 |
| Total | 6538 | 0.0 | 38 | 34 | 52 | 55 | 85 | 22.24 |
| P2 GET /announcements/{id} | 3258 | 0.0 | 36 | 32 | 50 | 53 | 81 | 11.17 |

Full HTML report: report/index.html
