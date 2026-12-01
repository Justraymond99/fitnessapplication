"use strict";
/* ========================================
   TF.TRACKER WORKOUT LOG
   ======================================== */
const logWorkoutForm = document.getElementById("logWorkoutForm");
if (logWorkoutForm) {
  const workoutName = document.getElementById("workoutName");
  const workoutMinutes = document.getElementById("workoutMinutes");
  const logMessage = document.getElementById("logMessage");
  const workoutHistory = document.getElementById("workoutHistory");
  const requestedWorkout = new URLSearchParams(window.location.search).get(
    "workout",
  );
  if (
    [...workoutName.options].some((option) => option.value === requestedWorkout)
  ) {
    workoutName.value = requestedWorkout;
  }
  let savedWorkouts = TrackerStorage.read();
  function displayWorkouts() {
    workoutHistory.innerHTML = "";
    if (savedWorkouts.length === 0) {
      const emptyItem = document.createElement("li");
      emptyItem.textContent = "No workouts recorded yet.";
      workoutHistory.appendChild(emptyItem);
    }

    savedWorkouts
      .slice()
      .reverse()
      .forEach(function (workout) {
        const item = document.createElement("li");
        item.textContent = workout.name + " - " + workout.minutes + " minutes";
        workoutHistory.appendChild(item);
      });
  }
  logWorkoutForm.addEventListener("submit", function (event) {
    event.preventDefault();
    if (!logWorkoutForm.reportValidity()) return;
    const name = workoutName.value;
    const minutes = Number(workoutMinutes.value);
    if (!name || !Number.isInteger(minutes) || minutes < 1 || minutes > 600) {
      logMessage.textContent = "Please enter a valid workout and duration.";

      return;
    }
    const newWorkout = {
      name: name,
      minutes: minutes,
      date: new Date().toISOString(),
    };
    // Read again so a save in another tab is not overwritten by this page's cache.
    const nextWorkouts = [...TrackerStorage.read(), newWorkout];
    if (!TrackerStorage.write(nextWorkouts)) {
      logMessage.textContent =
        "Unable to save. Please enable browser storage and try again.";
      return;
    }
    savedWorkouts = nextWorkouts;
    logMessage.textContent = "Workout saved successfully!";
    displayWorkouts();
    logWorkoutForm.reset();
  });
  displayWorkouts();
}
