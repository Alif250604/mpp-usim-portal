# Performance run: login

- Date: 2026-11-17 12:45 +08:00
- Target: https://localhost:8443
- Load: 50 concurrent users, ramp-up 60 s, hold 300 s
- Machine: Intel(R) Core(TM) i5-8365U CPU @ 1.60GHz, 15.8 GB RAM
- Targets (Table 5.2, to confirm): 95th percentile < 3000 ms, errors < 1 %
- **Result: meets both targets** (all measured requests together)

| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |
|---|---|---|---|---|---|---|---|---|
| P1 POST /login | 2784 | 0.0 | 685 | 597 | 1020 | 1264 | 1745 | 9.41 |
| Total | 5594 | 0.0 | 390 | 426 | 852 | 1064 | 1616 | 18.78 |
| P1 GET /login | 2810 | 0.0 | 98 | 40 | 140 | 410 | 1292 | 9.44 |

Full HTML report: report/index.html
