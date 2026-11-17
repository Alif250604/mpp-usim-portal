# Performance run: login

- Date: 2026-11-17 13:01 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P1 POST /login | 2923 | 0.0 | 554 | 513 | 739 | 839 | 1165 | 9.90 |
| Total | 5875 | 0.0 | 298 | 332 | 638 | 740 | 986 | 19.75 |
| P1 GET /login | 2952 | 0.0 | 45 | 39 | 54 | 75 | 231 | 9.93 |

Full HTML report: report/index.html
