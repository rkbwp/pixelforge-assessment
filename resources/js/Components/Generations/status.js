export const statusStyles = {
    pending: 'bg-gray-100 text-gray-700',
    queued: 'bg-yellow-100 text-yellow-800',
    processing: 'bg-blue-100 text-blue-800',
    succeeded: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

export const statusLabels = {
    pending: 'Sending',
    queued: 'Queued',
    processing: 'Drawing',
    succeeded: 'Done',
    failed: 'Failed',
};

export const progressText = {
    pending: 'Sending to Pixelforge…',
    queued: 'Waiting in line…',
    processing: 'Drawing…',
};
