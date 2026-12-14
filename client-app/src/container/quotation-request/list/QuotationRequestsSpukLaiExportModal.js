import React, { useState } from 'react';
import moment from 'moment';

import Modal from '../../../components/modal/Modal';
import InputDate from '../../../components/form/InputDate';

function QuotationRequestsSpukLaiExportModal({ closeModal, confirmAction }) {
    const [dateBegin, setDateBegin] = useState(
        moment()
            .startOf('year')
            .format('YYYY-MM-DD')
    );
    const [dateEnd, setDateEnd] = useState(
        moment()
            .endOf('year')
            .format('YYYY-MM-DD')
    );
    const [errors, setErrors] = useState({});

    const handleConfirm = () => {
        const newErrors = {};

        if (!dateBegin) {
            newErrors.dateBegin = 'Vul een geldige begindatum in';
        }

        if (!dateEnd) {
            newErrors.dateEnd = 'Vul een geldige einddatum in';
        } else if (dateBegin && dateBegin > dateEnd) {
            newErrors.dateEnd = 'De einddatum mag niet voor de begindatum liggen';
        }

        setErrors(newErrors);

        if (Object.keys(newErrors).length > 0) {
            return;
        }

        confirmAction(dateBegin, dateEnd);
    };

    return (
        <Modal
            buttonConfirmText="Spuk rapport LAI"
            buttonClassName={'btn-success'}
            closeModal={closeModal}
            confirmAction={handleConfirm}
            title="Spuk rapport LAI"
        >
            <div className="row">
                <InputDate
                    label={'Begindatum'}
                    size={'col-sm-6'}
                    divSize={'col-sm-12'}
                    name={'dateBegin'}
                    value={dateBegin}
                    onChangeAction={value => {
                        setDateBegin(value);
                        setErrors({});
                    }}
                    error={!!errors.dateBegin}
                    errorMessage={errors.dateBegin || ''}
                />
            </div>
            <div className="row">
                <InputDate
                    label={'Einddatum'}
                    size={'col-sm-6'}
                    divSize={'col-sm-12'}
                    name={'dateEnd'}
                    value={dateEnd}
                    onChangeAction={value => {
                        setDateEnd(value);
                        setErrors({});
                    }}
                    error={!!errors.dateEnd}
                    errorMessage={errors.dateEnd || ''}
                />
            </div>
        </Modal>
    );
}

export default QuotationRequestsSpukLaiExportModal;
