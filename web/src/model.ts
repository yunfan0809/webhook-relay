export type Delivery = {
  event: string;
  mode: string;
  status: string;
  attempts: number;
  generation: number;
};
export function receive(
  rows: Delivery[],
  event: string,
  mode: string,
  bad: boolean,
) {
  if (bad) throw Error("簽章錯誤或已逾時");
  const existing = rows.find((r) => r.event === event);
  if (existing && existing.mode !== mode) throw Error("事件內容衝突");
  if (existing) return true;
  rows.unshift({ event, mode, status: "queued", attempts: 0, generation: 0 });
  return false;
}
export function tick(row: Delivery) {
  if (!["queued", "retrying"].includes(row.status)) return;
  row.attempts++;
  const failed =
    !row.generation &&
    (row.mode === "offline" || (row.mode === "flaky" && row.attempts === 1));
  row.status = failed ? (row.attempts >= 3 ? "dead" : "retrying") : "sent";
}
export function replay(row: Delivery) {
  if (row.status !== "dead") throw Error("僅可重送死信");
  row.generation++;
  row.status = "queued";
  row.attempts = 0;
}
