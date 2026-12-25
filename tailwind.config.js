/** @type {import('tailwindcss').Config} */
export default {
  darkMode: "class",
  content: ["./index.html", "./src/**/*.{js,jsx,ts,tsx}"],
  theme: {
    extend: {
      colors: {
        // Indigo is for what can be pressed. Green, amber and red say how things are.
        brand: {
          50: "#f1f0ff", 100: "#e5e4ff", 200: "#cfccff", 300: "#b0aaff", 400: "#9a94ff", 500: "#5f56e8",
          600: "#372ed1", 700: "#2e26b0", 800: "#28228f", 900: "#211d70", 950: "#141144",
          DEFAULT: "#372ed1",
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
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      boxShadow: {
        card:   "none",
        cardDk: "none",
      },
    },
  },
  plugins: [],
};
