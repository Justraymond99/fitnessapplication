"use strict";
/* ========================================
   TF.TRACKER WORKOUT SEARCH AND FILTERS
   ======================================== */
const searchInput = document.getElementById("workoutSearch");
const filterButtons = document.querySelectorAll(".filter-btn");
const workoutCards = document.querySelectorAll(".workout-card");
const noWorkoutsMessage = document.getElementById("noWorkoutsMessage");
let selectedCategory = "all";
if (searchInput && filterButtons.length > 0) {
  function updateWorkouts() {
    const searchText = searchInput.value.toLowerCase().trim();
    let visibleCount = 0;
    workoutCards.forEach(function (card) {
      const workoutName = card.querySelector("h3").textContent.toLowerCase();
      const workoutCategory = card.getAttribute("data-category");
      const matchesSearch = workoutName.includes(searchText);
      const matchesCategory =
        selectedCategory === "all" || workoutCategory === selectedCategory;
      if (matchesSearch && matchesCategory) {
        card.hidden = false;
        visibleCount++;
      } else {
        card.hidden = true;
      }
    });
    if (noWorkoutsMessage) {
      noWorkoutsMessage.hidden = visibleCount > 0;
    }
  }
  searchInput.addEventListener("input", updateWorkouts);
  filterButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      selectedCategory = button.getAttribute("data-filter");
      filterButtons.forEach(function (btn) {
        btn.classList.remove("active");
        btn.setAttribute("aria-pressed", "false");
      });
      button.classList.add("active");
      button.setAttribute("aria-pressed", "true");
      updateWorkouts();
    });
  });
  updateWorkouts();
}
