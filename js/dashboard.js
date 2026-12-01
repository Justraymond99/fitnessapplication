"use strict";
/* ========================================
   TF.TRACKER AUTOMATIC DASHBOARD
   ======================================== */
const dashboard = document.querySelector(".dashboard");
if (dashboard) {
  const workouts = TrackerStorage.read();

  const totalWorkouts = workouts.length;
  let totalMinutes = 0;

  workouts.forEach(function (workout) {
    totalMinutes += Number(workout.minutes) || 0;
  });
  document.getElementById("totalWorkouts").textContent = totalWorkouts;
  document.getElementById("totalMinutes").textContent = totalMinutes;

  /* ====================================
       WEEKLY PROGRESS
       ==================================== */
  const weeklyGoal = 60;
  let strengthMinutes = 0;
  let cardioMinutes = 0;
  let coreMinutes = 0;
  const weekStart = new Date();

  weekStart.setDate(weekStart.getDate() - 6);
  weekStart.setHours(0, 0, 0, 0);
  const now = new Date();
  workouts.forEach(function (workout) {
    const workoutDate = new Date(workout.date);
    if (isNaN(workoutDate.getTime())) {
      return;
    }
    if (workoutDate < weekStart || workoutDate > now) {
      return;
    }
    const name = workout.name;
    const minutes = Number(workout.minutes) || 0;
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
       GOALS ACHIEVED
       ==================================== */
  let goalsAchieved = 0;

  if (strengthMinutes >= weeklyGoal) {
    goalsAchieved++;
  }

  if (cardioMinutes >= weeklyGoal) {
    goalsAchieved++;
  }

  if (coreMinutes >= weeklyGoal) {
    goalsAchieved++;
  }
  document.getElementById("goalsAchieved").textContent = goalsAchieved;

  /* ====================================
       RECENT WORKOUTS
       ==================================== */
  const recentList = document.getElementById("recentWorkoutsList");
  recentList.innerHTML = "";
  const recentWorkouts = workouts.slice(-5).reverse();
  if (recentWorkouts.length === 0) {
    recentList.textContent = "No workouts recorded yet.";
  } else {
    recentWorkouts.forEach(function (workout) {
      const row = document.createElement("div");

      row.className = "recent-workout-item";
      const info = document.createElement("div");
      const name = document.createElement("h3");

      name.textContent = workout.name;
      const duration = document.createElement("p");

      duration.textContent = workout.minutes + " Minutes";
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
}
