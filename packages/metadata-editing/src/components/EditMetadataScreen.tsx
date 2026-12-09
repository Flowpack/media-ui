import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useApolloClient } from '@apollo/client';
import { useRecoilValue, useSetRecoilState } from 'recoil';

import { endpointsState, selectedAssetIdsState, selectedAssetIdState } from '@media-ui/core/src/state';
import { ASSET } from '@media-ui/core/src/queries';
import { assetUpdatedEvent } from '@media-ui/core/src/events';
import { useEvent } from '@media-ui/core/src/hooks';

import classes from './EditMetadataScreen.module.css';
import { metadataEditorVisibleState } from '../index';
import { Icon } from '@neos-project/react-ui-components';
import { useNotify } from '@media-ui/core';
import { selectedAssetSourceIdState } from '@media-ui/feature-asset-sources';

const EditMetadataScreen: React.FC = () => {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const iframeRef = useRef<HTMLIFrameElement>(null);
    const endpoints = useRecoilValue(endpointsState);
    const selectedAssetSourceId = useRecoilValue(selectedAssetSourceIdState);
    const selectedAssetIds = useRecoilValue(selectedAssetIdsState(selectedAssetSourceId));
    const selectedAssetId = useRecoilValue(selectedAssetIdState);
    const setEditMetadataScreenVisible = useSetRecoilState(metadataEditorVisibleState);
    const [isLoading, setIsLoading] = useState(true);
    const Notify = useNotify();
    const client = useApolloClient();
    const assetUpdated = useEvent(assetUpdatedEvent);

    const assetIdentitiesToEdit = useMemo(
        () => (selectedAssetIds.length > 0 ? selectedAssetIds : selectedAssetId ? [selectedAssetId] : []),
        [selectedAssetIds, selectedAssetId]
    );

    // Open the dialog when the component is mounted
    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) return;

        dialog.showModal();

        // Listen for the dialog close event (triggered by ESC key or clicking outside)
        const handleClose = () => {
            setEditMetadataScreenVisible(false);
        };

        dialog.addEventListener('close', handleClose);
        return () => {
            dialog.removeEventListener('close', handleClose);
        };
    }, [setEditMetadataScreenVisible]);

    // Listen for messages from the iframe to close the dialog
    useEffect(() => {
        const handleMessage = (event: MessageEvent) => {
            // Verify the message is coming from our iframe
            if (event.source === iframeRef.current?.contentWindow) {
                if (event.data?.type === 'closeDialog') {
                    dialogRef.current?.close();
                    setEditMetadataScreenVisible(false);
                    if (event.data.showSuccessMessage) {
                        Notify.ok('The metadata has been successfully updated.');

                        // The metadata is stored outside of the asset, so the cached asset does not
                        // change on its own and has to be refetched to show the new values.
                        // Only the edited assets are refetched - the asset list and the inspector
                        // both read the same normalized cache entry.
                        void Promise.all(
                            assetIdentitiesToEdit.map((assetIdentity) =>
                                client.query({
                                    query: ASSET,
                                    variables: {
                                        id: assetIdentity.assetId,
                                        assetSourceId: assetIdentity.assetSourceId,
                                    },
                                    fetchPolicy: 'network-only',
                                })
                            )
                        );

                        // Tell the components that display the asset that it has changed, so that
                        // they can refetch it themselves - the cache update alone does not make
                        // an already rendered asset update itself.
                        assetIdentitiesToEdit.forEach((assetIdentity) => assetUpdated(assetIdentity));
                    }
                }
            }
        };

        window.addEventListener('message', handleMessage);
        return () => window.removeEventListener('message', handleMessage);
    }, [Notify, setEditMetadataScreenVisible, client, assetIdentitiesToEdit, assetUpdated]);

    // Adjust height of dialog to content of iframe
    React.useEffect(() => {
        const iframe = iframeRef.current;
        if (!iframe) return;

        const handleLoad = () => {
            const iframeDocument = iframe.contentWindow?.document;
            if (!iframeDocument) return;

            // Hide the loading spinner once iframe has loaded
            setIsLoading(false);

            // Set initial height
            iframe.style.height = `80vh`;
        };

        iframe.addEventListener('load', handleLoad);
        return () => iframe.removeEventListener('load', handleLoad);
    }, []);

    if (selectedAssetIds.length === 0 && !selectedAssetId) {
        return null;
    }

    const endpointUriWithParameters = new URL(endpoints.editMetadata, window.location.origin);
    endpointUriWithParameters.searchParams.set(
        'assetIds',
        JSON.stringify(assetIdentitiesToEdit.map((assetIdentity) => assetIdentity.assetId))
    );
    endpointUriWithParameters.searchParams.set('assetSourceId', selectedAssetSourceId);

    return (
        <dialog className={classes.editMetadataScreen} ref={dialogRef}>
            {isLoading && (
                <div className={classes.loadingContainer}>
                    <Icon icon="spinner" spin={true} size="2x" />
                </div>
            )}
            <iframe
                src={endpointUriWithParameters.toString()}
                ref={iframeRef}
                style={{ display: isLoading ? 'none' : 'block' }}
            />
        </dialog>
    );
};

export default React.memo(EditMetadataScreen);
