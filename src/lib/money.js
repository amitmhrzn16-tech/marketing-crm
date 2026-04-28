const npr = new Intl.NumberFormat("en-NP", {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

export function fmtNpr(n) {
  return `Rs. ${npr.format(Number(n ?? 0))}`;
}
