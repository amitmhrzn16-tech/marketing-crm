/** The box in the New vendor scene packs itself as the form fills up: 0 is empty, 1 is taped shut. */
let full = 0;
const ears = new Set();
export const fillBox = (n) => { full = n; for (const f of ears) f(n); };
export const onBox = (f) => { ears.add(f); if (full > 0) f(full); return () => ears.delete(f); };
