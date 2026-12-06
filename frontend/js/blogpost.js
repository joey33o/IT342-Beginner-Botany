document.addEventListener("DOMContentLoaded", () => {
  const title = document.getElementById("blogPostTitle");
  const meta = document.getElementById("blogPostMeta");
  const status = document.getElementById("blogPostStatus");
  const image = document.getElementById("blogPostImage");
  const description = document.getElementById("blogPostDescription");
  // Read the selected post ID from links such as blogpost.html?id=12.
  const blogId = new URLSearchParams(window.location.search).get("id");

  // Use one error state for invalid links and failed/missing posts.
  const showError = (message) => {
    title.textContent = "Blog post unavailable";
    status.textContent = message;
    meta.textContent = "";
    image.hidden = true;
    description.textContent = "";
  };

  if (!blogId || !/^[1-9]\d*$/.test(blogId)) {
    showError("This blog link is invalid.");
    return;
  }

  async function loadBlogPost() {
    try {
      // The FE proxy forwards this request to the backend's single-post endpoint.
      const response = await fetch(`/blogAPI?id=${encodeURIComponent(blogId)}`, {
        headers: { Accept: "application/json" },
      });
      const data = await response.json();

      if (!response.ok || data.status !== "success" || !data.blog) {
        throw new Error(data.message || "Could not load this blog post.");
      }

      const blog = data.blog;
      // Use textContent for database text so it is displayed as text, not markup.
      title.textContent = blog.header;
      meta.textContent = [
        blog.username ? `By ${blog.username}` : "",
        blog.created_at || "",
      ]
        .filter(Boolean)
        .join(" · ");
      image.src = blog.image_path;
      image.alt = blog.header;
      image.hidden = false;
      description.textContent = blog.description;
      status.hidden = true;
      document.title = `${blog.header} | Beginner Botany`;
    } catch (error) {
      console.error("Could not load blog post:", error);
      showError("Could not load this blog post. Please try again later.");
    }
  }

  loadBlogPost();
});
