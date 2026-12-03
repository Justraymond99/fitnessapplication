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
      const name = workout.workout_name;
      const minutes = Number(workout.duration_minutes) || 0;
      if (name === "Push-Ups" || name === "Squats" || name === "Lunges") {
        strengthMinutes += minutes;
      } else if (name === "Jumping Jacks") {
        cardioMinutes += minutes;
      } else if (name === "Plank" || name === "Crunches") {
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

  async function loadDashboard() {
    try {
      const data = await TrackerApi.request("dashboard.php");
      showStats(data);
      // Goals, BMI and AI cards stay hidden until we know the user is logged in.
      document.querySelectorAll("[data-needs-login]").forEach((card) => {
        card.hidden = false;
      });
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
