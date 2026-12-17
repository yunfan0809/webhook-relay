<script setup lang="ts">
import { demo, error, reset } from "./client";
</script>
<template>
  <header>
    <b class="brand"><span class="icon">◩</span> Webhook Relay</b
    ><a href="https://github.com/yunfan0809/webhook-relay">GitHub ↗</a>
  </header>
  <div class="hero">
    <div>
      <small>ENGINEERING PORTFOLIO　/　03</small>
      <h1>機台事件監控</h1>
      <p>從接收簽章到重送死信，追蹤每筆事件的狀態。</p>
    </div>
    <div class="controls">
      <b class="chip">{{ demo ? "● 瀏覽器模擬" : "● Docker API" }}</b
      ><button class="quiet" @click="reset">重設工作階段 ↺</button>
    </div>
  </div>
  <p v-if="error" role="alert">{{ error }}</p>
  <slot />
  <footer>
    {{
      demo
        ? "資料僅在此頁運算，重新整理即清除。"
        : "本機示範資料存於資料庫，重設會切換到新帳號。"
    }}　<a href="https://github.com/yunfan0809/webhook-relay#readme"
      >技術文件 ↗</a
    >
  </footer>
</template>
