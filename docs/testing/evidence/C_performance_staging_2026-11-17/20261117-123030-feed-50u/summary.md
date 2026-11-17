# Performance run: feed

- Date: 2026-11-17 12:35 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P2 GET /announcements | 3242 | 0.0 | 47 | 43 | 57 | 67 | 132 | 11.08 |
| Total | 6458 | 0.0 | 47 | 41 | 54 | 64 | 134 | 22.08 |
| P2 GET /announcements/{id} | 3216 | 0.0 | 46 | 39 | 51 | 59 | 170 | 11.06 |

Full HTML report: report/index.html
