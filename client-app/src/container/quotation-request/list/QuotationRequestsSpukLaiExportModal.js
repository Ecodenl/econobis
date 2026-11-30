import React, { useState } from 'react';

import Modal from '../../../components/modal/Modal';
import InputDate from '../../../components/form/InputDate';

function QuotationRequestsSpukLaiExportModal({ closeModal, confirmAction }) {
    const [dateBegin, setDateBegin] = useState('');
    const [dateEnd, setDateEnd] = useState('');
    const [errors, setErrors] = useState({});

    const handleConfirm = () => {
        let newErrors = {};

        if (!dateBegin) {
            newErrors.dateBegin = true;
        }

        if (!dateEnd) {
            newErrors.dateEnd = true;
        }

        if (dateBegin && dateEnd && dateBegin > dateEnd) {
            newErrors.dateBegin = true;
            newErrors.dateEnd = true;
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
                <div className="col-md-12">
                    <InputDate
                        label={'Van'}
                        size={'col-sm-6'}
                        divSize={'col-sm-6'}
                        name={'dateBegin'}
                        value={dateBegin}
                        onChangeAction={value => {
                            setDateBegin(value);
                            setErrors(prevErrors => ({ ...prevErrors, dateBegin: false }));
                        }}
                        error={errors.dateBegin}
                        errorMessage={'Vul een geldige van-datum in'}
                    />
                </div>
            </div>
            <div className="row">
                <div className="col-md-12">
                    <InputDate
                        label={'Tot'}
                        size={'col-sm-6'}
                        divSize={'col-sm-6'}
                        name={'dateEnd'}
                        value={dateEnd}
                        onChangeAction={value => {
                            setDateEnd(value);
                            setErrors(prevErrors => ({ ...prevErrors, dateEnd: false }));
                        }}
                        error={errors.dateEnd}
                        errorMessage={'Vul een geldige tot-datum in (niet voor de van-datum)'}
                    />
                </div>
            </div>
        </Modal>
    );
}

export default QuotationRequestsSpukLaiExportModal;
