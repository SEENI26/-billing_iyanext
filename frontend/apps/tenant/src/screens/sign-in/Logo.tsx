/** The official logo file, untouched. The file has wide empty margins, so the box shows only the drawing; its width sets the size. */
export function Logo({ className = '' }: { className?: string }) {
  return (
    <span className={`relative block aspect-[1350/474] overflow-hidden ${className}`}>
      <img src="/brand/iyanext-logo.svg" alt="IYANEXT" width={1536} height={1024} className="absolute left-[-7.26%] top-[-43.46%] h-auto w-[113.78%] max-w-none" />
    </span>
  )
}
