// Resources for the saved icons of inputs that mount together, such as Matrix blocks, are asked for in one request.
// Craft's session lock would otherwise make the editor's next request wait for one from every input.

type Preload = {
    input: Record<string, unknown>;
    resolve: (payload: Record<string, any>) => void;
    reject: (error: unknown) => void;
};

const queues = new Map<string, Preload[]>();

const send = async (controller: string): Promise<void> => {
    const preloads = queues.get(controller) ?? [];
    queues.delete(controller);

    try {
        const response = await Craft.sendActionRequest('POST', `icon-picker/${controller}/resources-for-inputs`, {
            data: { inputs: preloads.map(({ input }) => input) },
        });

        preloads.forEach(({ resolve, reject }, index) => {
            const payload = response.data?.inputs?.[index];

            if (payload) {
                resolve(payload);
            } else {
                reject(new Error('The icon’s resources aren’t available for this input.'));
            }
        });
    } catch (error) {
        preloads.forEach(({ reject }) => reject(error));
    }
};

export const preloadResources = (controller: string, input: Record<string, unknown>): Promise<Record<string, any>> => (
    new Promise((resolve, reject) => {
        const queue = queues.get(controller);

        if (queue) {
            queue.push({ input, resolve, reject });
            return;
        }

        queues.set(controller, [{ input, resolve, reject }]);
        queueMicrotask(() => void send(controller));
    })
);
