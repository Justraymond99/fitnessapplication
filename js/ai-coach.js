"use strict";
/* ========================================
   TF.TRACKER AI FITNESS ASSISTANT
   Only runs when the user clicks the button. The OpenAI key stays on the server.
   Everything from the server is shown with textContent, never as HTML.
   ======================================== */
const aiButton = document.getElementById("aiButton");
if (aiButton) {
  const aiLoading = document.getElementById("aiLoading");
  const aiError = document.getElementById("aiError");
  const aiResult = document.getElementById("aiResult");

  aiButton.addEventListener("click", async function () {
    aiButton.disabled = true;
    aiLoading.hidden = false;
    aiError.textContent = "";
    aiResult.hidden = true;

    try {
      const data = await TrackerApi.request("ai-coach.php", "POST", {});
      const tip = data.recommendation;
      document.getElementById("aiFocus").textContent = tip.focus;
      document.getElementById("aiTip").textContent = tip.tip;
      const list = document.getElementById("aiExercises");
      list.innerHTML = "";
      tip.exercises.forEach(function (exercise) {
        const item = document.createElement("li");
        item.textContent = exercise;
        list.appendChild(item);
      });
      aiResult.hidden = false;
    } catch (error) {
      aiError.textContent = error.message;
    } finally {
      aiLoading.hidden = true;
      aiButton.disabled = false;
    }
  });
}
