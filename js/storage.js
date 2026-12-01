"use strict";

// Shared browser-only persistence. Keep the original key to preserve existing logs.
const TrackerStorage = {
  key: "tfTrackerLogs",

  read() {
    try {
      const records = JSON.parse(localStorage.getItem(this.key) || "[]");
      if (!Array.isArray(records)) return [];
      return records.filter(
        (record) =>
          record &&
          typeof record.name === "string" &&
          record.name.trim() &&
          Number.isFinite(Number(record.minutes)) &&
          Number(record.minutes) >= 1 &&
          Number(record.minutes) <= 600,
      );
    } catch {
      return [];
    }
  },

  write(records) {
    try {
      localStorage.setItem(this.key, JSON.stringify(records));
      return true;
    } catch {
      return false;
    }
  },
};
