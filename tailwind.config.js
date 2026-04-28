/** @type {import('tailwindcss').Config} */
export default {
  darkMode: "class",
  content: ["./index.html", "./src/**/*.{js,jsx,ts,tsx}"],
  theme: {
    extend: {
      colors: {
        brand: {
          DEFAULT: "hsl(161 93% 30%)",    // emerald primary (matches reference)
          deep:    "hsl(161 93% 24%)",
          soft:    "hsl(166 76% 96%)",
          ring:    "hsl(161 93% 30%)",
        },
        status: {
          new:           "hsl(215 76% 56%)",
          "new-bg":      "hsl(215 76% 95%)",
          inprogress:    "hsl(38 92% 50%)",
          "inprogress-bg":"hsl(38 92% 95%)",
          added:         "hsl(160 84% 39%)",
          "added-bg":    "hsl(160 84% 95%)",
        },
        revenue:   "hsl(172 66% 40%)",
        "revenue-bg": "hsl(172 66% 95%)",
      },
      borderRadius: {
        xl: "1rem",
        "2xl": "1.25rem",
        "3xl": "1.75rem",
        brand: "2.375rem", // reference radius
      },
      fontFamily: {
        sans: ['Poppins', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      boxShadow: {
        card:   "0 1px 2px rgba(15,23,42,0.04), 0 1px 3px rgba(15,23,42,0.06)",
        cardDk: "0 1px 2px rgba(0,0,0,0.3), 0 1px 3px rgba(0,0,0,0.4)",
      },
    },
  },
  plugins: [],
};
