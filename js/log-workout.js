"use strict";
/* ========================================
   TF.TRACKER WORKOUT LOG
   Workouts are saved in the database through api/workouts.php.
   ======================================== */
const logWorkoutForm = document.getElementById("logWorkoutForm");
if (logWorkoutForm) {
  const workoutName = document.getElementById("workoutName");
  const workoutMinutes = document.getElementById("workoutMinutes");
  const workoutSets = document.getElementById("workoutSets");
  const workoutReps = document.getElementById("workoutReps");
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

  function showHistoryMessage(text) {
    workoutHistory.innerHTML = "";
    const item = document.createElement("li");
    item.textContent = text;
    workoutHistory.appendChild(item);
  }

  function displayWorkouts(workouts) {
    workoutHistory.innerHTML = "";
    if (workouts.length === 0) {
      showHistoryMessage("No workouts recorded yet.");
      return;
    }
    workouts.forEach(function (workout) {
      const item = document.createElement("li");
      let text = workout.workout_name + " - " + workout.duration_minutes + " minutes";
      if (Number(workout.total_sets) > 0) {
        text += " (" + workout.total_sets + " sets, " + workout.total_reps + " reps total)";
      }
      item.textContent = text;
      workoutHistory.appendChild(item);
    });
  }

  async function loadWorkouts() {
    try {
      const data = await TrackerApi.request("workouts.php");
      displayWorkouts(data.workouts);
    } catch (error) {
      if (error.status === 401) {
        TrackerApi.showLoginPrompt(logMessage);
        showHistoryMessage("Log in to see your workout history.");
      } else {
        showHistoryMessage(error.message);
      }
    }
  }

  const saveButton = logWorkoutForm.querySelector('[type="submit"]');
  let saving = false;

  logWorkoutForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    // A double click must not save the same workout twice.
    if (saving) return;
    if (!logWorkoutForm.reportValidity()) return;

    const workout = {
      workout_name: workoutName.value,
      duration_minutes: workoutMinutes.value,
    };
    // Sets and reps are optional but go together.
    if (workoutSets.value || workoutReps.value) {
      workout.sets = workoutSets.value;
      workout.reps = workoutReps.value;
    }

    saving = true;
    if (saveButton) saveButton.disabled = true;
    try {
      await TrackerApi.request("workouts.php", "POST", workout);
    } catch (error) {
      if (error.status === 401) {
        TrackerApi.showLoginPrompt(logMessage);
      } else {
        logMessage.textContent = error.message;
      }
      return;
    } finally {
      // Always allow saving again, so a failed save can be retried.
      saving = false;
      if (saveButton) saveButton.disabled = false;
    }
    logMessage.textContent = "Workout saved successfully!";
    logWorkoutForm.reset();
    loadWorkouts();
  });
  loadWorkouts();
}
