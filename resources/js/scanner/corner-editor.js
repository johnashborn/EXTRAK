// The corners screen: four dots to drag onto the corners of the page, with a magnifier, because a finger covers what it
// points at. It lives inside the scanPhone component and changes that one's `corners` (0 to 1, from the top left,
// clockwise) over its `view` of the photo.

const LOUPE = 132; // CSS pixels
const ZOOM = 2.5;

const clamp = (v) => Math.min(1, Math.max(0, v));

export const cornerEditor = () => ({
    names: ['Top left corner', 'Top right corner', 'Bottom right corner', 'Bottom left corner'],
    held: null, // the corner being moved
    grip: [0, 0], // from the middle of its dot to the finger

    init() {
        this.$watch('step', (step) => {
            if (step === 'corners') this.$nextTick(() => this.paint());
        });
    },

    paint() {
        const photo = this.$refs.photo;
        photo.width = this.view.width;
        photo.height = this.view.height;
        photo.getContext('2d').drawImage(this.view, 0, 0);
    },

    grab(k, event) {
        const box = this.$refs.photo.getBoundingClientRect();
        const [x, y] = this.corners[k];
        this.grip = [event.clientX - box.left - x * box.width, event.clientY - box.top - y * box.height];
        event.currentTarget.setPointerCapture(event.pointerId);
        this.move(k, x, y);
    },

    drag(k, event) {
        if (this.held !== k || !event.currentTarget.hasPointerCapture(event.pointerId)) return;
        const box = this.$refs.photo.getBoundingClientRect();
        this.move(k, (event.clientX - this.grip[0] - box.left) / box.width, (event.clientY - this.grip[1] - box.top) / box.height);
    },

    /** The arrow keys move a corner a little, and with Shift a lot. */
    nudge(k, event) {
        const way = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
        if (!way) return;
        event.preventDefault();
        const step = event.shiftKey ? 0.02 : 0.002;
        this.move(k, this.corners[k][0] + way[0] * step, this.corners[k][1] + way[1] * step);
    },

    move(k, x, y) {
        this.held = k;
        this.corners[k] = [clamp(x), clamp(y)];
        this.magnify();
    },

    letGo() {
        this.held = null;
    },

    /** Draws what is around the held corner, larger, with the two sides of the page that meet there. */
    magnify() {
        const loupe = this.$refs.loupe;
        const pen = loupe.getContext('2d');
        const size = loupe.width;
        const { width, height } = this.view;
        const [x, y] = this.corners[this.held];
        const span = (LOUPE / ZOOM / this.$refs.photo.getBoundingClientRect().width) * width; // photo pixels shown
        pen.fillStyle = '#19181F'; // outside the photo
        pen.fillRect(0, 0, size, size);
        pen.drawImage(this.view, x * width - span / 2, y * height - span / 2, span, span, 0, 0, size, size);

        for (const [colour, thick] of [['#FFFFFF', 7], ['#330066', 3]]) {
            pen.strokeStyle = colour;
            pen.lineWidth = thick;
            pen.beginPath();
            for (const next of [1, 3]) {
                const [nx, ny] = this.corners[(this.held + next) % 4];
                const [dx, dy] = [(nx - x) * width, (ny - y) * height];
                const far = size / (Math.hypot(dx, dy) || 1);
                pen.moveTo(size / 2, size / 2);
                pen.lineTo(size / 2 + dx * far, size / 2 + dy * far);
            }
            pen.stroke();
        }
    },

    /** Four corners that no sheet can have: two sides cross, or three corners are nearly in one line. */
    crossed() {
        return this.corners.some(([x, y], k) => {
            const [ax, ay] = this.corners[(k + 1) % 4];
            const [bx, by] = this.corners[(k + 2) % 4];

            return (ax - x) * (by - ay) - (ay - y) * (bx - ax) < 0.004;
        });
    },

    /** The page's outline for the drawing over the photo, which is 100 wide and 100 high. */
    outline() {
        return `M${this.corners.map(([x, y]) => `${(x * 100).toFixed(2)} ${(y * 100).toFixed(2)}`).join('L')}Z`;
    },
});
