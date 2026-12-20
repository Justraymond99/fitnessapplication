"use strict";
/* ========================================
   TF.TRACKER AUTOMATIC DASHBOARD
   Numbers come from the database through api/dashboard.php.
   ======================================== */
const dashboard = document.querySelector(".dashboard");
if (dashboard) {
  const dashboardMessage = document.getElementById("dashboardMessage");

  function showStats(data) {
    document.getElementById("totalWorkouts").textContent = data.total_workouts;
    document.getElementById("totalMinutes").textContent = data.total_minutes;

    /* ====================================
         WEEKLY PROGRESS
         (the server sends only the last 7 days of workouts)
         ==================================== */
    const weeklyGoal = 60;
    let strengthMinutes = 0;
    let cardioMinutes = 0;
    let coreMinutes = 0;

    data.week_workouts.forEach(function (workout) {
      // The server decides each workout's category (see api/dashboard.php).
      const minutes = Number(workout.duration_minutes) || 0;
      if (workout.category === "strength") {
        strengthMinutes += minutes;
      } else if (workout.category === "cardio") {
        cardioMinutes += minutes;
      } else if (workout.category === "core") {
        coreMinutes += minutes;
      }
    });
    function calculateProgress(minutes) {
      return Math.min(Math.round((minutes / weeklyGoal) * 100), 100);
    }

    const strengthProgress = calculateProgress(strengthMinutes);
    const cardioProgress = calculateProgress(cardioMinutes);
    const coreProgress = calculateProgress(coreMinutes);
    document.getElementById("strengthPercent").textContent =
      strengthProgress + "%";
    document.getElementById("strengthBar").style.width = strengthProgress + "%";
    document.getElementById("cardioPercent").textContent = cardioProgress + "%";
    document.getElementById("cardioBar").style.width = cardioProgress + "%";
    document.getElementById("corePercent").textContent = coreProgress + "%";
    document.getElementById("coreBar").style.width = coreProgress + "%";

    /* ====================================
         WEEKLY CATEGORY GOALS ACHIEVED
         ==================================== */
    let goalsAchieved = 0;
    if (strengthMinutes >= weeklyGoal) goalsAchieved++;
    if (cardioMinutes >= weeklyGoal) goalsAchieved++;
    if (coreMinutes >= weeklyGoal) goalsAchieved++;
    document.getElementById("goalsAchieved").textContent = goalsAchieved;

    /* ====================================
         RECENT WORKOUTS
         ==================================== */
    const recentList = document.getElementById("recentWorkoutsList");
    recentList.innerHTML = "";
    if (data.recent_workouts.length === 0) {
      recentList.textContent = "No workouts recorded yet.";
      return;
    }
    data.recent_workouts.forEach(function (workout) {
      const row = document.createElement("div");
      row.className = "recent-workout-item";
      const info = document.createElement("div");
      const name = document.createElement("h3");
      name.textContent = workout.workout_name;
      const duration = document.createElement("p");
      duration.textContent = workout.duration_minutes + " Minutes";
      const status = document.createElement("span");
      status.className = "completed";
      status.textContent = "Completed";
      info.appendChild(name);
      info.appendChild(duration);
      row.appendChild(info);
      row.appendChild(status);
      recentList.appendChild(row);
    });
  }

  /* ====================================
       WORKOUT SUMMARY LOG
       (full history from api/workouts.php, newest first, up to 100)
       ==================================== */
  const summaryLog = document.getElementById("summaryLog");
  const summaryTotals = document.getElementById("summaryTotals");

  function showSummaryMessage(text) {
    summaryLog.innerHTML = "";
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 5;
    cell.textContent = text;
    row.appendChild(cell);
    summaryLog.appendChild(row);
  }

  function formatDate(value) {
    // workout_date is "YYYY-MM-DD HH:MM:SS"; build a local date so it doesn't shift a day.
    const parts = String(value).slice(0, 10).split("-").map(Number);
    if (parts.length !== 3 || parts.some(isNaN)) return value;
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString(
      undefined,
      { year: "numeric", month: "short", day: "numeric" },
    );
  }

  async function loadWorkoutSummary() {
    try {
      const data = await TrackerApi.request("workouts.php");
      const workouts = data.workouts || [];
      summaryLog.innerHTML = "";
      if (workouts.length === 0) {
        summaryTotals.textContent = "";
        showSummaryMessage("No workouts recorded yet.");
        return;
      }
      let minutes = 0;
      workouts.forEach(function (workout) {
        minutes += Number(workout.duration_minutes) || 0;
        const hasSets = Number(workout.total_sets) > 0;
        const row = document.createElement("tr");
        [
          formatDate(workout.workout_date),
          workout.workout_name,
          workout.duration_minutes + " min",
          hasSets ? workout.total_sets : "—",
          hasSets ? workout.total_reps : "—",
        ].forEach(function (value) {
          const cell = document.createElement("td");
          cell.textContent = value;
          row.appendChild(cell);
        });
        summaryLog.appendChild(row);
      });
      summaryTotals.textContent =
        "Showing " +
        workouts.length +
        (workouts.length === 1 ? " workout" : " workouts") +
        " · " +
        minutes +
        " minutes" +
        (workouts.length === 100 ? " (latest 100)" : "");
    } catch (error) {
      summaryTotals.textContent = "";
      showSummaryMessage(error.message);
    }
  }

  async function loadDashboard() {
    try {
      const data = await TrackerApi.request("dashboard.php");
      showStats(data);
      // Goals, BMI and AI cards stay hidden until we know the user is logged in.
      document.querySelectorAll("[data-needs-login]").forEach((card) => {
        card.hidden = false;
      });
      loadWorkoutSummary();
      document.dispatchEvent(new CustomEvent("dashboard-ready"));
    } catch (error) {
      if (error.status === 401) {
        TrackerApi.showLoginPrompt(dashboardMessage);
      } else {
        dashboardMessage.textContent = error.message;
      }
    }
  }
  loadDashboard();
}
