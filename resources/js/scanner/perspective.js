// How a flat sheet looks through a camera. Corners run top left, top right, bottom right, bottom left, in pixels.

const FOCAL = 0.75; // a phone's main camera: focal length as a share of the photo's long edge

/** The perspective map from the unit square to four corners, as the eight numbers that `through` takes. */
export function squareTo([[x0, y0], [x1, y1], [x2, y2], [x3, y3]]) {
    const [dx1, dx2, sx] = [x1 - x2, x3 - x2, x0 - x1 + x2 - x3];
    const [dy1, dy2, sy] = [y1 - y2, y3 - y2, y0 - y1 + y2 - y3];
    const d = dx1 * dy2 - dx2 * dy1;
    const g = (sx * dy2 - dx2 * sy) / d;
    const h = (dx1 * sy - sx * dy1) / d;

    return [x1 - x0 + g * x1, x3 - x0 + h * x3, x0, y1 - y0 + g * y1, y3 - y0 + h * y3, y0, g, h];
}

/** Where the place (u, v) of the unit square is in the photo. */
export function through(m, u, v) {
    const d = m[6] * u + m[7] * v + 1;

    return [(m[0] * u + m[1] * v + m[2]) / d, (m[3] * u + m[4] * v + m[5]) / d];
}

/** Width over height of the real sheet, undoing the tilt of the camera (Zhang and He, "Whiteboard scanning"). */
export function trueRatio(corners, width, height) {
    const f = FOCAL * Math.max(width, height);
    const [m1, m2, m4, m3] = corners.map(([x, y]) => [x - width / 2, y - height / 2, 1]);
    const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
    const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
    const k2 = dot(cross(m1, m4), m3) / dot(cross(m2, m4), m3);
    const k3 = dot(cross(m1, m4), m2) / dot(cross(m3, m4), m2);
    const length = (k, m) => Math.hypot((k * m[0] - m1[0]) / f, (k * m[1] - m1[1]) / f, k - 1);
    const ratio = length(k2, m2) / length(k3, m3);

    return Number.isFinite(ratio) ? Math.min(6, Math.max(1 / 6, ratio)) : 1;
}
