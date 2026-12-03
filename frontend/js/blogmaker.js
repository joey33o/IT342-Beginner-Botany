window.authReady.then((username) => {
  if (username) {
    console.log("Logged in as: " + username);
  }
});

document.addEventListener("DOMContentLoaded", () => {
  const form =
    document.querySelector(".blog-maker-form") ||
    document.querySelector("form");
  if (!form) return;

  const photoInput = document.getElementById("add-photo");
  // Use the form's actual IDs so validation reads the entered text.
  const headerInput = document.getElementById("blog-header");
  const descriptionInput = document.getElementById("blog-description");
  const submitBtn = form.querySelector('button[type="submit"]');
  const uploadZone = document.querySelector(".photo-upload-zone");
  const photoStatus = document.getElementById("photo-upload-status");

  const showPhoto = (file) => {
    if (!photoStatus) return;

    photoStatus.textContent = file ? `Selected: ${file.name}` : "";
    photoStatus.classList.toggle("is-visible", Boolean(file));
  };

  if (photoInput) {
    photoInput.addEventListener("change", () => {
      showPhoto(photoInput.files && photoInput.files[0]);
    });
  }

  if (uploadZone && photoInput) {
    uploadZone.addEventListener("dragover", (event) => {
      event.preventDefault();
      uploadZone.classList.add("is-dragover");
    });

    uploadZone.addEventListener("dragleave", (event) => {
      if (!uploadZone.contains(event.relatedTarget)) {
        uploadZone.classList.remove("is-dragover");
      }
    });

    uploadZone.addEventListener("drop", (event) => {
      event.preventDefault();
      uploadZone.classList.remove("is-dragover");

      const file = event.dataTransfer.files[0];
      if (!file) return;

      // Put the dropped file in the input so the existing submit flow uploads it.
      const transfer = new DataTransfer();
      transfer.items.add(file);
      photoInput.files = transfer.files;
      showPhoto(file);
    });
  }

  form.addEventListener("reset", () => {
    showPhoto(null);
    if (uploadZone) uploadZone.classList.remove("is-dragover");
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    const header = headerInput ? headerInput.value.trim() : "";
    const description = descriptionInput ? descriptionInput.value.trim() : "";
    const photoFile =
      photoInput && photoInput.files ? photoInput.files[0] : null;

    if (!photoFile) {
      alert("Please select a photo before publishing.");
      return;
    }

    if (!header || !description) {
      alert("Please enter both a header and a description.");
      return;
    }

    const formData = new FormData();
    formData.append("blog_photo", photoFile);
    formData.append("blog_header", header);
    formData.append("blog_description", description);

    const originalText = submitBtn ? submitBtn.textContent : "Publish Post";
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = "Publishing...";
    }

    try {
      const response = await fetch("/html/submitBlog.html", {
        method: "POST",
        credentials: "include",
        body: formData,
      });

      const data = await response.json();

      if (!response.ok || !data.success) {
        alert(data.message || "Could not publish blog post.");
        return;
      }

      alert("Blog post published!");
      form.reset();
    } catch (error) {
      console.error("Error submitting blog:", error);
      alert("Something went wrong while publishing. Please try again.");
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
      }
    }
  });
});
