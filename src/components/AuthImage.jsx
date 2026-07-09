import { useEffect, useState } from "react";
import { api } from "../lib/api";

/**
 * <img> for API-served files that require the bearer token (visit photos,
 * client attachments): fetches the blob with auth and renders an object URL.
 */
export default function AuthImage({ path, alt = "", className = "", onClick }) {
  const [src, setSrc] = useState(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let url = null;
    let cancelled = false;
    api.blob(path)
      .then((b) => {
        if (cancelled) return;
        url = URL.createObjectURL(b);
        setSrc(url);
      })
      .catch(() => !cancelled && setFailed(true));
    return () => {
      cancelled = true;
      if (url) URL.revokeObjectURL(url);
    };
  }, [path]);

  if (failed) {
    return <div className={`grid place-items-center bg-slate-100 text-xs text-slate-400 dark:bg-slate-800 ${className}`}>unavailable</div>;
  }
  if (!src) {
    return <div className={`animate-pulse bg-slate-200 dark:bg-slate-800 ${className}`} />;
  }
  return <img src={src} alt={alt} className={className} onClick={onClick} />;
}
