document.addEventListener("DOMContentLoaded", () => {
  // Match API results to the carousel slides in their existing order.
  const slides = Array.from(
    document.querySelectorAll(".featured-section .slide"),
  );

  async function loadFeaturedBlogs() {
    try {
      // The FE proxy routes this URL to the backend featured-blogs endpoint.
      const response = await fetch("/html/FeaturedPlants.html", {
        method: "GET",
        headers: { Accept: "application/json" },
      });

      if (!response.ok) {
        throw new Error(
          `Featured blogs request failed: HTTP ${response.status}`,
        );
      }

      const data = await response.json();
      if (data.status !== "success" || !Array.isArray(data.blogs)) {
        throw new Error("The featured blogs response was invalid.");
      }

      // Populate only valid entries; unused slides remain disabled.
      data.blogs.slice(0, slides.length).forEach((blog, index) => {
        const slide = slides[index];
        const linkButton = slide.querySelector(".featured-blog-link");
        const image = slide.querySelector("img");
        const caption = slide.querySelector(".slide-caption");
        const blogId = Number(blog.id);

        if (
          !linkButton ||
          !image ||
          !caption ||
          !Number.isSafeInteger(blogId) ||
          blogId < 1 ||
          typeof blog.image_path !== "string" ||
          !blog.image_path ||
          typeof blog.header !== "string" ||
          typeof blog.description !== "string"
        ) {
          return;
        }

        image.src = blog.image_path;
        image.alt = blog.header;
        caption.textContent = blog.header;
        linkButton.disabled = false;
        linkButton.setAttribute("aria-label", `Read blog: ${blog.header}`);
        // Open the shared detail page with this post's database ID.
        linkButton.addEventListener("click", () => {
          window.location.assign(
            `/html/blogpost.html?id=${encodeURIComponent(blogId)}`,
          );
        });
      });
    } catch (error) {
      // Leave the default slides disabled if the request or response fails.
      console.error("Could not load featured blogs:", error);
    }
  }

  loadFeaturedBlogs();
});
