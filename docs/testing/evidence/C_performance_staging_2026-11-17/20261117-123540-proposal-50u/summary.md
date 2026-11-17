# Performance run: proposal

- Date: 2026-11-17 12:40 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: does NOT meet the targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| Total | 2517 | 1.99 | 99 | 94 | 172 | 196 | 273 | 8.90 |
| P3 POST /proposals (with PDF) | 1246 | 2.01 | 149 | 140 | 196 | 226 | 303 | 4.50 |
| P3 GET /proposals/new | 1271 | 1.97 | 49 | 46 | 65 | 79 | 152 | 4.50 |

Full HTML report: report/index.html
