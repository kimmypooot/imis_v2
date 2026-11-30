/**
 * Splits a position title from its parenthetical, the former title it
 * keeps: "Senior Personnel Specialist (Senior Human Resource Specialist)"
 * → { main: "Senior Personnel Specialist", aside: "(Senior Human Resource Specialist)" }.
 * A title without one comes back whole, with `aside` null.
 */
export function splitPositionTitle(title) {
    const text = (title ?? '').trim();
    const match = text.match(/^(.+?)\s*(\([^()]+\))$/);

    return match ? { main: match[1], aside: match[2] } : { main: text, aside: null };
}
