"use strict";
/* ========================================
   TF.TRACKER GOALS AND BMI / PROGRESS CARDS
   Goals: api/goals.php   Progress and BMI: api/progress.php
   ======================================== */
const goalsList = document.getElementById("goalsList");
if (goalsList) {
  const goalForm = document.getElementById("goalForm");
  const goalMessage = document.getElementById("goalMessage");
  const progressForm = document.getElementById("progressForm");
  const progressMessage = document.getElementById("progressMessage");
  const latestBmi = document.getElementById("latestBmi");
  const progressHistory = document.getElementById("progressHistory");

  const goalTypeNames = {
    weight_loss: "Weight loss",
    weight_gain: "Weight gain",
    maintenance: "Maintenance",
    strength: "Strength",
    consistency: "Consistency",
    other: "Other",
  };

  /* ---------- Goals ---------- */
  function displayGoals(goals) {
    goalsList.innerHTML = "";
    if (goals.length === 0) {
      goalsList.textContent = "No goals yet. Add your first goal below.";
      return;
    }
    goals.forEach(function (goal) {
      const row = document.createElement("div");
      row.className = "recent-workout-item";

      const info = document.createElement("div");
      const title = document.createElement("h3");
      title.textContent = goalTypeNames[goal.goal_type] + ": " + goal.description;
      const details = document.createElement("p");
      let detailText = "Status: " + goal.status;
      if (goal.target_weight_kg) detailText += " | Target: " + goal.target_weight_kg + " kg";
      if (goal.target_date) detailText += " | By " + goal.target_date;
      details.textContent = detailText;
      info.appendChild(title);
      info.appendChild(details);
      row.appendChild(info);

      // Active goals get a button to finish them; finished goals can be reopened.
      const button = document.createElement("button");
      button.type = "button";
      button.className = "completed";
      const newStatus = goal.status === "active" ? "completed" : "active";
      button.textContent = goal.status === "active" ? "Mark complete" : "Reopen";
      button.addEventListener("click", function () {
        changeGoalStatus(goal.goal_id, newStatus);
      });
      row.appendChild(button);
      goalsList.appendChild(row);
    });
  }

  async function loadGoals() {
    try {
      const data = await TrackerApi.request("goals.php");
      displayGoals(data.goals);
    } catch (error) {
      goalMessage.textContent = error.message;
    }
  }

  async function changeGoalStatus(goalId, status) {
    try {
      await TrackerApi.request("goals.php", "PUT", { goal_id: goalId, status: status });
      goalMessage.textContent = "";
      loadGoals();
    } catch (error) {
      goalMessage.textContent = error.message;
    }
  }

  goalForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (!goalForm.reportValidity()) return;
    try {
      await TrackerApi.request("goals.php", "POST", {
        goal_type: document.getElementById("goalType").value,
        description: document.getElementById("goalDescription").value,
        target_weight_kg: document.getElementById("goalTargetWeight").value,
        target_date: document.getElementById("goalTargetDate").value,
      });
    } catch (error) {
      goalMessage.textContent = error.message;
      return;
    }
    goalMessage.textContent = "Goal saved!";
    goalForm.reset();
    loadGoals();
  });

  /* ---------- BMI and progress ---------- */
  function displayProgress(records) {
    progressHistory.innerHTML = "";
    if (records.length === 0) {
      latestBmi.textContent = "No measurements yet.";
      return;
    }
    const latest = records[0];
    latestBmi.textContent =
      "Latest BMI: " + latest.bmi + " (" + latest.weight_kg + " kg, " + latest.height_cm + " cm, " + latest.log_date + ")";
    records.forEach(function (record) {
      const item = document.createElement("li");
      item.textContent =
        record.log_date + " - " + record.weight_kg + " kg, " + record.height_cm + " cm, BMI " + record.bmi;
      progressHistory.appendChild(item);
    });
  }

  async function loadProgress() {
    try {
      const data = await TrackerApi.request("progress.php");
      displayProgress(data.progress);
    } catch (error) {
      progressMessage.textContent = error.message;
    }
  }

  progressForm.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (!progressForm.reportValidity()) return;
    try {
      const data = await TrackerApi.request("progress.php", "POST", {
        weight_kg: document.getElementById("progressWeight").value,
        height_cm: document.getElementById("progressHeight").value,
      });
      displayProgress(data.progress);
      progressMessage.textContent = "Measurement saved!";
      progressForm.reset();
    } catch (error) {
      progressMessage.textContent = error.message;
    }
  });

  // dashboard.js fires this once it knows the user is logged in.
  document.addEventListener("dashboard-ready", function () {
    loadGoals();
    loadProgress();
  });
}
