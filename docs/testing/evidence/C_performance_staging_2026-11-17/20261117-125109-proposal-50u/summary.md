# Performance run: proposal

- Date: 2026-11-17 12:56 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| Total | 2534 | 0.99 | 92 | 92 | 156 | 179 | 236 | 8.86 |
| P3 POST /proposals (with PDF) | 1258 | 1.27 | 139 | 135 | 179 | 201 | 257 | 4.46 |
| P3 GET /proposals/new | 1276 | 0.71 | 45 | 45 | 56 | 70 | 130 | 4.46 |

Full HTML report: report/index.html
