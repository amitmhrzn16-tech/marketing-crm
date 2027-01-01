const PATHS = {
  today: "M4 11 12 4l8 7v9H4zM10 20v-6h4v6",
  leads: "M4 5h16l-6 8v6l-4 2v-8z",
  vendors: "M4 9h16l-1-5H5zM5 9v11h14V9M10 20v-6h4v6",
  posts: "M4 6h16v14H4zM4 10h16M8 3v4M16 3v4",
  messages: "M4 5h16v11H9l-5 4z",
  agents: "M5 9h14v10H5zM12 9V5M9 13v2M15 13v2M2 13v3M22 13v3",
  field: "M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11zM12 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4z",
  reports: "M5 20V10M12 20V4M19 20v-7",
  connections: "M9 15l6-6M8 8 5 11a4 4 0 0 0 6 6l1-1M16 16l3-3a4 4 0 0 0-6-6l-1 1",
  settings: "M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4",
  todos: "M5 12l4 4L19 7",
  more: "M4 7h16M4 12h16M4 17h16",
  close: "M18 6 6 18M6 6l12 12",
  fold: "M6 9l6 6 6-6",
};

export default function Icon({ name, size = 19 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className="shrink-0">
      <path d={PATHS[name]} />
    </svg>
  );
}
