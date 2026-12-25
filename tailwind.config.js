/** @type {import('tailwindcss').Config} */
export default {
  darkMode: "class",
  content: ["./index.html", "./src/**/*.{js,jsx,ts,tsx}"],
  theme: {
    extend: {
      colors: {
        // The Packrs website's colours. Ink and sun carry the brand; teal marks a link. Green, amber and red say how things are.
        ink: "#071631",
        sun: { DEFAULT: "#ffd91a", deep: "#e9bd00", pale: "#fff6c9" },
        // What gets pressed: ink on white, and sun on dark (index.css).
        press: { DEFAULT: "rgb(var(--press) / <alpha-value>)", over: "rgb(var(--press-over) / <alpha-value>)" },
        onpress: "rgb(var(--onpress) / <alpha-value>)",
        brand: {
          50: "#e8f7f5", 100: "#cdefeb", 200: "#a3e2db", 300: "#70d3c9", 400: "#43c6b9", 500: "#0d8a80",
          600: "#08766d", 700: "#065e57", 800: "#054a45", 900: "#053a36", 950: "#04211f",
          DEFAULT: "#08766d",
        },
        slate: {
          50: "#f6f7fa", 100: "#edf0f5", 200: "#dbe0ea", 300: "#c0c8d8", 400: "#8b97ad", 500: "#5d6a84",
          600: "#41506b", 700: "#2b3a57", 800: "#1b2c4c", 900: "#0d1f40", 950: "#071631",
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
        md: "0.7rem",
        lg: "0.8rem",
        xl: "1rem",
        "2xl": "1.25rem",
        "3xl": "1.75rem",
        brand: "2.375rem", // reference radius
      },
      fontFamily: {
        sans: ['Anek Latin', 'Noto Sans Devanagari', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      boxShadow: {
        card:   "none",
        cardDk: "none",
      },
    },
  },
  plugins: [],
};
