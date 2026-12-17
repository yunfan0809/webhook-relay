<script setup lang="ts">
import { ref, onMounted, onUnmounted } from "vue";
import { api, demo, pending, task } from "./client";
import { receive, tick, replay, type Delivery } from "./model";
import Frame from "./Frame.vue";
const rows = ref<Delivery[]>([]),
  event = ref("E1001"),
  mode = ref("normal"),
  bad = ref(false),
  note = ref("尚未送出事件"),
  uid = ref(0);
const labels: Record<string, string> = {
  queued: "等待中",
  retrying: "重試中",
  sent: "已送達",
  dead: "死信",
};
async function sync() {
  if (demo) return;
  const data = await api<{ uid: number; events: Delivery[] }>("events");
  rows.value = data.events;
  uid.value = data.uid;
}
let timer: number;
onMounted(() => {
  if (!demo) task(sync);
  timer = window.setInterval(() => {
    if (demo) rows.value.forEach(tick);
    else if (rows.value.some((r) => ["queued", "retrying"].includes(r.status)))
      task(sync);
  }, 1500);
});
onUnmounted(() => clearInterval(timer));
function send() {
  note.value = "";
  task(async () => {
    const duplicate = demo
      ? receive(rows.value, event.value, mode.value, bad.value)
      : (
          await api<{ duplicate: boolean }>(
            "simulate?bad=" + Number(bad.value),
            { event: event.value, mode: mode.value },
          )
        ).duplicate;
    note.value = duplicate
      ? "已識別重複事件，未再次入列"
      : "已接收，等待背景處理";
    if (demo) rows.value = rows.value.slice(0, 50);
    await sync();
  });
}
function retry(row: Delivery) {
  task(async () => {
    if (demo) replay(row);
    else await api("events/" + row.event + "/replay", {});
    note.value = "已模擬下游恢復並重新入列";
    if (demo) rows.value = rows.value.slice(0, 50);
    await sync();
  });
}
</script>
<template>
  <Frame
    ><main>
      <section>
        <small>01　DEVICE SIMULATOR</small>
        <h2>模擬機台發送</h2>
        <form @submit.prevent="send">
          <label
            >事件編號<input
              v-model="event"
              required
              pattern="E[0-9]{1,12}"
              title="E 加上 1 至 12 位數字"
          /></label>
          <button
            type="button"
            class="quiet"
            @click="event = 'E' + String(Date.now()).slice(-10)"
          >
            產生新編號
          </button>
          <label
            >下游狀態<select v-model="mode">
              <option value="normal">正常送達</option>
              <option value="flaky">第一次失敗，第二次恢復</option>
              <option value="offline">持續離線，三次後轉死信</option>
            </select></label
          >
          <label
            >簽章<select v-model="bad">
              <option :value="false">有效</option>
              <option :value="true">錯誤簽章</option>
            </select></label
          >
          <button class="wide" :disabled="pending">送出事件 →</button>
          <p role="status">{{ note }}</p>
        </form>
        <h3>測試重複事件</h3>
        <p>保留相同編號再送一次，確認只產生一筆紀錄。換情境時請產生新編號。</p>
      </section>
      <aside aria-live="polite">
        <div class="banner">
          最近 50 筆 · 送達 / 接收<strong
            >{{ rows.filter((r) => r.status === "sent").length }} /
            {{ rows.length }}</strong
          >
          <p>
            {{
              demo ? "簽章及佇列皆為瀏覽器模擬" : "接收路徑 /api/hooks/" + uid
            }}
          </p>
        </div>
        <div class="line">
          <b>投遞紀錄</b
          ><button v-if="!demo" class="quiet" @click="task(sync)">更新</button>
        </div>
        <p v-if="!rows.length">
          選「持續離線」並送出，觀察三次失敗後的死信，再模擬復原重送。
        </p>
        <div v-for="r in rows" :key="r.event" class="line">
          <div>
            <b>{{ r.event }}</b>
            <p>
              {{ r.mode }} · 第 {{ r.generation + 1 }} 輪 · 嘗試
              {{ r.attempts }} 次
            </p>
          </div>
          <b class="chip">{{ labels[r.status] }}</b>
          <button
            v-if="r.status === 'dead' || (!demo && r.status !== 'sent')"
            :disabled="pending"
            @click="retry(r)"
          >
            {{ r.status === "dead" ? "復原重送" : "停滯 120 秒後補送" }}
          </button>
        </div>
      </aside>
    </main></Frame
  >
</template>
