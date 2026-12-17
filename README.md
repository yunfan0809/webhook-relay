# Webhook Relay ｜ 機台事件監控

[線上操作](https://yunfan0809.github.io/webhook-relay/) · [OpenAPI 契約](openapi.json) · [CI 與部署紀錄](https://github.com/yunfan0809/webhook-relay/actions)

**Vue 3 · TypeScript · Laravel 12 · PHP 8.3 · Sanctum · MySQL 8 · Redis Queue**

機台在網路不穩時可能重複通知，接收端也可能暫時離線。這個專案將接收、驗證、排隊、處理和人工重送拆成可觀察的步驟。

1. 保留 E1001 送兩次，第一次入列，第二次被識別為重複通知。
2. 產生新編號，選「持續離線」後送出。第三次失敗會進入死信狀態。按「復原重送」，觀察第二輪成功。
3. 換新編號並選錯誤簽章，事件會在入列前遭拒。

## 兩種執行方式

公開展示由 [TypeScript 模擬器](web/src/model.ts) 在瀏覽器計算，重新整理會清空。Docker 版使用相同的 [Vue 介面](web/src/App.vue)，透過 HTTP 連到獨立 API，資料存於本機 Docker volume。兩種版本均使用虛構範例。

需要 Docker Compose v2 與可連線下載映像檔的環境。進入專案根目錄執行下列指令，開啟 [本機介面](http://127.0.0.1:8813/)。

```sh
git clone https://github.com/yunfan0809/webhook-relay.git
cd webhook-relay
docker compose up --build --wait --wait-timeout 210
```

```mermaid
flowchart LR
  Vue --> Nginx -->|/api| API
  API --> MySQL
  API --> Redis --> Worker --> MySQL
```

Nginx 只綁定本機 8813，將 /api 轉送到 api:8080。先 POST /api/session 取得 token，再帶 Authorization: Bearer <token> 及 Accept: application/json。工作階段採用 Sanctum，四小時到期。重設會建立新工作階段，原有資料仍保留在資料庫。示範帳號及預設密碼只適用本機，請勿對外發布 Compose 服務。

## 接收與投遞

[Receiver](api/app/Receiver.php) 用原始請求位元組檢查 HMAC-SHA256，時間偏差上限 300 秒，以 hash_equals 比較。事件編號為 E 加 1 至 12 位數字。MySQL 以 (user_id,event) 做唯一約束，在會員列鎖內拒絕同號異內容，成功提交後才送進 Redis。相同內容重送回傳 duplicate=true。

| API | 契約 |
|---|---|
| GET /api/events | 回傳 uid 和最近 50 筆 events |
| POST /api/simulate | 示範機台，伺服器簽章後進入相同接收器。加 ?bad=1 模擬錯誤 |
| POST /api/hooks/{uid} | 機台入口，使用下方簽章。202 表示已接收或重複，401 簽章或時間錯誤，409 同號衝突，422 格式錯誤 |
| POST /api/events/{event}/replay | 重新排入死信或停滯超過 120 秒的任務，其他狀態回傳 409 |

```json
{"event":"E1001","mode":"offline"}
```

X-Time 使用 Unix 秒數。X-Signature 是以 WEBHOOK_SECRET 為金鑰，對 uid、時間和原始 JSON 用英文句點串接後，計算出的十六進位小寫摘要。空白或欄位順序改變都要重簽。[smoke.mjs](smoke.mjs) 是可執行的簽章客戶端。Compose 預設金鑰 local-demo-only 僅供本機測試，正式整合需按機台區分與輪替金鑰。

[Deliver](api/app/Jobs/Deliver.php) 在獨立 worker 執行。normal 立即成功，flaky 初次失敗，offline 連續失敗。重試間隔為 2、4 秒，第三次失敗標記 dead。人工重送增加 generation，讓延遲到達的舊任務失效，並假設下游已復原。deliveries 保存每筆事件的當前狀態和本輪嘗試數，receipts 以 delivery_id 為主鍵，成功寫入即代表模擬下游收件，沒有連線到真實機台。

資料庫提交與 Redis 入列之間仍有中斷窗口。可從停滯狀態人工補送。正式部署可加 transactional outbox 與下游冪等鍵，避免宣稱跨系統恰好一次投遞。Pages 模式每 1.5 秒推進一次模擬，僅保留最近 50 筆，沒有實際驗簽。

## 驗證重點

[PHPUnit](api/tests/Feature/DeliveryTest.php) 檢查過期、原文遭改、重複及衝突事件、舊任務、重送與唯一收據。HTTP 測試透過真實 Redis worker 等待三次失敗後復原。排查時執行 docker compose logs --tail 50 worker。

## 測試、部署與排查

```sh
sh check.sh
docker compose ps
docker compose logs --tail 50 api
docker compose down
```

[check.sh](check.sh) 建置容器，建置前端時執行 [Vitest](web/src/model.test.ts)、vue-tsc 和 Vite，接著執行後端測試及 [HTTP 整合測試](smoke.mjs)。成功時最後輸出 PASS。Docker 可能重用已通過測試的建置快取，可用 docker compose build --no-cache web 強制重跑。測試使用新的示範工作階段，不清空資料庫。停止服務會保留 volume。

若出現 502，先看 api 和 db 日誌，確認資料庫初始化完成。若工作階段失效，按右上角重設。更新前端或後端後請重建容器。修改範例規則時，同步修改兩套實作與相對應的測試。

[GitHub Actions](.github/workflows/verify.yml) 在 PR 和 main 執行檢查，通過後僅從 main 以 Vite demo 模式建置並發布 web/dist。自行 fork 時請在 Settings → Pages 將來源選為 GitHub Actions。部署不會上傳資料庫、後端環境變數或容器。
