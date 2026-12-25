/** The Packrs website's 3D scenes, one for each group of the menu. `sky` is the scene's own colour, `drop` how far its picture hangs below the band. */
const pictures = import.meta.glob("../assets/scenes/*.webp", { eager: true, query: "?url", import: "default" });
const files = import.meta.glob("../assets/scenes/*.bin", { eager: true, query: "?url", import: "default" });

const scene = (name, sky, drop = 24) => ({ name, sky, drop, picture: pictures[`../assets/scenes/${name}.webp`], file: files[`../assets/scenes/${name}.bin`] });

export const SCENES = {
  today: scene("services", "#d4ebfb"),
  leads: scene("door-to-door-pickup", "#d9f0cb"),
  vendors: scene("online-business-delivery", "#e0d6ff"),
  posts: scene("ecommerce-fulfillment", "#ffd9e3"),
  messages: scene("contact", "#bfe9e3"),
  field: scene("coverage", "#cdeafb"),
  reports: scene("rates", "#ffe26b"),
  connections: scene("intra-valley-transport", "#d3e2ff"),
  newVendor: scene("book", "#ddf3c0"),
  todos: scene("book", "#ddf3c0"),
  signIn: scene("same-day-delivery", "#ffddb0"),
  lost: scene("lost", "#d6e6fa"),
};
