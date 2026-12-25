import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import { ApiError } from './api'

/** Puts the server's complaints beside the boxes they are about. Returns what belongs to no box. */
export function placeErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, known: readonly string[]): string | null {
  if (!(error instanceof ApiError)) throw error
  let placed = false
  const loose: string[] = []
  for (const [key, messages] of Object.entries(error.errors)) {
    if (known.includes(key)) {
      setError(key as Path<T>, { message: messages[0] ?? error.message }, { shouldFocus: !placed })
      placed = true
    } else loose.push(messages[0] ?? error.message)
  }
  return loose[0] ?? (placed ? null : error.message)
}
