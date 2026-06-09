import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import { resolve } from "node:path";

// Two build targets share this config:
//   • default ("web")   → served by Laravel from /build, talks to a same-origin /api
//   • "mobile" (Capacitor APK) → assets loaded from the local file system inside the
//     Android WebView (relative base), talking to the deployed API over HTTPS.
export default defineConfig(({ mode }) => {
  const isMobile = mode === "mobile";

  return {
    plugins: [react()],
    // Relative base so the WebView resolves assets from capacitor://localhost
    // instead of an absolute /build/ path that doesn't exist on-device.
    base: isMobile ? "./" : "/build/",
    define: isMobile
      ? {
          // The packaged app can't use a relative /api — bake in the deployed origin.
          "import.meta.env.VITE_API_URL": JSON.stringify(
            process.env.VITE_API_URL ||
              "https://marketing.packrscourier.com.np/api"
          ),
        }
      : {},
    build: {
      outDir: resolve(__dirname, isMobile ? "dist-mobile" : "public/build"),
      emptyOutDir: true,
      manifest: !isMobile,
    },
    server: {
      port: 5173,
      proxy: {
        "/api": {
          target: process.env.VITE_API_TARGET || "http://127.0.0.1:8000",
          changeOrigin: true,
        },
      },
    },
  };
});
