import { it, expect } from "vitest";
import { receive, tick, replay, type Delivery } from "./model";
it.each([
  ["normal", 1],
  ["flaky", 2],
  ["offline", 3],
] as const)("delivery %s", (mode, n) => {
  const rows: Delivery[] = [];
  expect(receive(rows, "E1", mode, false)).toBe(false);
  expect(receive(rows, "E1", mode, false)).toBe(true);
  expect(rows).toHaveLength(1);
  const row = rows[0];
  for (let i = 0; i < 4; i++) tick(row);
  expect(row.attempts).toBe(n);
  if (mode === "offline") {
    expect(row.status).toBe("dead");
    replay(row);
    tick(row);
  }
  expect(row.status).toBe("sent");
  expect(() => replay(row)).toThrow();
});
it("rejects invalid signature", () =>
  expect(() => receive([], "E1", "normal", true)).toThrow());
